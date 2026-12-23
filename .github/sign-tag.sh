#!/usr/bin/env bash
# Create the annotated tag $1 at the commit $2, by default the commit of this run, and
# push it, signed without a key by gitsign: Sigstore certifies the identity of the
# running workflow, and verify-release.yml checks that it is the release workflow of
# this repository. A tag that GitHub has already, such as the one of an earlier run
# that failed after it pushed the tag, must be such a tag of the release workflow at
# that commit; any other fails. Sigstore and GitHub fail for a moment now and then, so
# every step that asks them tries three times.
#   bash .github/sign-tag.sh v1.2.3 [commit]
# With verify, it only checks that the tag on GitHub is one that the release workflow
# signed, at the given commit, and fails for any other tag: a tag of this repository,
# or of the one named last, such as the blueprint that the blueprint bot updates from.
# It exits with 2 instead when it could not check the tag: without gitsign, or without
# an answer of GitHub or Sigstore.
#   bash .github/sign-tag.sh verify v1.2.3 commit [owner/repository]
# For the release bot and the blueprint bot only; it needs the permission
# id-token: write to sign and, in GH_TOKEN, a token that may push tags, or read them
# to verify.
# https://github.com/Dennis-Otto/repo-blueprint
set -euo pipefail

# Renovate moves the version, and pins.py of the blueprint writes its sha256.
# renovate: datasource=github-releases depName=sigstore/gitsign extractVersion=^v(?<version>.+)$
version=0.18.0
sha256=2bc625472a08fea3bb6a57982c7d8b4978d1032251d305ceef3bf2ded0ca4483
repo="$GITHUB_REPOSITORY"
if [[ "$1" == verify && -n "${4:-}" ]]; then
  repo="$4"
fi
remote="https://github.com/$repo.git"
issuer=https://token.actions.githubusercontent.com
release="https://github.com/$repo/.github/workflows/release.yml@refs/heads/main"

# gh hands the token to git, so that it appears in no URL and no file.
github() {
  git -c credential.helper= -c credential.helper='!gh auth git-credential' "$@"
}

# Runs the command up to three times, 10 and 20 seconds apart.
retry() {
  local attempt
  for attempt in 1 2 3; do
    if "$@"; then
      return 0
    fi
    if ((attempt == 3)); then
      return 1
    fi
    sleep $((attempt * 10))
  done
}

# The errors of Go's network, and of a service that doesn't answer, as gitsign names
# them when it can't reach Sigstore.
offline='dial tcp|i/o timeout|connection (refused|reset)|no such host|TLS handshake timeout'
offline+='|context deadline exceeded|Bad Gateway|Service Unavailable|Gateway Timeout'

# What gitsign says of the signature of the tag $2 in the repository $1, in the file $3:
# only of the last try, so that a first one without an answer doesn't stand for it.
signature() {
  (cd "$1" && "$gitsign" verify-tag "$2" \
    --certificate-identity "$release" --certificate-oidc-issuer "$issuer") >"$3" 2>&1
}

# Whether the tag $1 on GitHub is an annotated tag at the commit $2, signed by the
# release workflow: 1 when it isn't, 2 when that could not be checked. It runs in
# conditions, where bash doesn't stop at an error, so every step checks its own.
verify() {
  local tag="$1" commit="$2" repository name target log
  repository="$(mktemp -d)"
  git init --quiet "$repository"
  if ! retry github -C "$repository" fetch --quiet --depth=1 "$remote" "refs/tags/$tag:refs/tags/$tag"; then
    echo "::error::The tag $tag could not be fetched from GitHub."
    return 2
  fi
  if [[ "$(git -C "$repository" cat-file -t "refs/tags/$tag")" != tag ]]; then
    echo "::error::The tag $tag is not a signed tag; only the release workflow may create the tags of releases."
    return 1
  fi
  # The signature covers the name inside the tag, not the name of the ref: a new ref at
  # the signed tag of an older release would pass every other check.
  name="$(git -C "$repository" cat-file tag "refs/tags/$tag" | sed -n '/^$/q; s/^tag //p')"
  if [[ "$name" != "$tag" ]]; then
    echo "::error::The tag $tag is the signed tag $name of another version; only the release workflow may create the tags of releases."
    return 1
  fi
  target="$(git -C "$repository" rev-parse "refs/tags/$tag^{commit}")"
  if [[ "$target" != "$commit" ]]; then
    echo "::error::The tag $tag points at $target, not at the commit of the release, $commit."
    return 1
  fi
  log="$(mktemp)"
  if ! retry signature "$repository" "$tag" "$log"; then
    cat "$log"
    if grep --quiet --ignore-case --extended-regexp "$offline" "$log"; then
      echo "::error::The signature of the tag $tag could not be checked: Sigstore didn't answer."
      return 2
    fi
    echo "::error::The signature of the tag $tag isn't one of the release workflow."
    return 1
  fi
  cat "$log"
  echo "The tag $tag is signed by the release workflow, at $commit."
}

# gitsign through the API with the token in GH_TOKEN, which survives an outage of
# GitHub's downloads without a token (decision 0133); gh waits without a limit, so a
# call that stalls for five minutes ends and is tried again.
gitsign="$RUNNER_TEMP/gitsign"
if ! retry timeout --kill-after=10 300 gh release download "v$version" --repo sigstore/gitsign \
  --pattern "gitsign_${version}_linux_amd64" --output "$gitsign" --clobber; then
  echo "::error::gitsign $version could not be downloaded: GitHub failed three times (https://www.githubstatus.com)."
  exit 2
fi
if ! echo "$sha256  $gitsign" | sha256sum --check --strict; then
  echo "::error::The download of gitsign $version doesn't have the checksum it should have."
  exit 2
fi
chmod +x "$gitsign"

if [[ "$1" == verify ]]; then
  verified=0
  verify "$2" "$3" || verified=$?
  exit "$verified"
fi

tag="$1"
commit="${2:-$GITHUB_SHA}"
if ! pushed="$(retry github ls-remote --refs "$remote" "refs/tags/$tag")"; then
  echo "::error::The tags on GitHub could not be read."
  exit 1
fi
if [[ -n "$pushed" ]]; then
  # The tag of an earlier run, which failed after it pushed the tag.
  if verify "$tag" "$commit"; then
    exit 0
  fi
  exit 1
fi

# The commit of an earlier merge isn't in the shallow checkout of a later run.
if ! git cat-file -e "$commit^{commit}" 2>/dev/null; then
  retry github fetch --quiet --depth=1 "$remote" "$commit"
fi
git config user.name "The release bot of $GITHUB_REPOSITORY"
git config user.email "noreply@github.com"
git config gpg.format x509
git config gpg.x509.program "$gitsign"
for attempt in 1 2 3; do
  if git tag --sign --message "$tag" "$tag" "$commit" &&
    "$gitsign" verify-tag "$tag" \
      --certificate-identity "https://github.com/$GITHUB_WORKFLOW_REF" \
      --certificate-oidc-issuer "$issuer"; then
    break
  fi
  git tag --delete "$tag" >/dev/null 2>&1 || true
  if ((attempt == 3)); then
    echo "::error::The tag $tag could not be signed."
    exit 1
  fi
  sleep $((attempt * 10))
done

# A push can fail after GitHub took the tag, as with "fatal error in commit_refs", so
# what counts is the tag on GitHub; every attempt pushes the same signed tag.
signed="$(git rev-parse "refs/tags/$tag")"
for attempt in 1 2 3; do
  if github push "$remote" "refs/tags/$tag"; then
    exit 0
  fi
  pushed="$(github ls-remote --refs "$remote" "refs/tags/$tag" | cut -f 1)" || pushed=""
  if [[ "$pushed" == "$signed" ]]; then
    echo "GitHub has the tag $tag, although the push failed."
    exit 0
  fi
  if [[ -n "$pushed" ]]; then
    # Another tag came first; only one of the release workflow at this commit will do.
    if verify "$tag" "$commit"; then
      exit 0
    fi
    exit 1
  fi
  if ((attempt == 3)); then
    echo "::error::The tag $tag could not be pushed."
    exit 1
  fi
  sleep $((attempt * 10))
done
