"""The settings of a repository as code, the checklist of what only a person can do, a
new repository on GitHub with create, and doctor, whether create can run here; the
release app with app, and the steps of the bots, such as the changelog of a release.

    python3 blueprint.py settings check     compare .github/repository.toml with GitHub
    python3 blueprint.py settings apply     make GitHub match .github/repository.toml
    python3 blueprint.py checklist          the steps outside the API, and which are done
    python3 blueprint.py create [--private] the repository on GitHub of a new copy, set up
    python3 blueprint.py changelog ...      the changelog of a release (the release bot)
    python3 blueprint.py commit-overrides   the titles that release-please reads (the release bot)
    python3 blueprint.py release dependency-only ...
                                            whether a release of dependency updates merges itself
    python3 blueprint.py release checks ... whether the checks of the release pull request run
    python3 blueprint.py same-files ...     whether a pull request passed a check for the files of main
    python3 blueprint.py fragments [--fix]  check the fragments of the changelog in changelog.d/
    python3 blueprint.py notices ...        the licenses of the third-party components
    python3 blueprint.py update-commit ...  the pull request of an update (the blueprint bot)
    python3 blueprint.py bot-health ...     one issue per failing bot (the bot-health bot)
    python3 blueprint.py auto-merge ...     turn it on once for a pull request of a bot
    python3 blueprint.py next-branch        the next pull request for auto-merge up to date (the branch bot)
    python3 blueprint.py stale-runs [--dry-run]
                                            cancel the runs of commits that a newer push replaced
    python3 blueprint.py diagrams extract   the ```mermaid blocks as sources and pictures
    python3 blueprint.py diagrams ...       keep, commit and report (the diagram bots)
    python3 blueprint.py pages [--fix]      the READMEs and docs in one column, for phones
    python3 blueprint.py advisories [--fix] the rules of Renovate for what osv-scanner.toml accepts
    python3 blueprint.py locks [--fix]      whether Renovate reads the header of each lock file
    python3 blueprint.py locks --compile [--fix]
                                            whether each lock file keeps its pins when compiled
    python3 blueprint.py site-check site    what the built website promises (the check docs)
    python3 blueprint.py website automation DIR --site-name NAME
                                            the page of the automation, for another generator
    python3 blueprint.py website pages SITE --site-url URL
                                            fit its pages as the hooks do, for another generator
    python3 blueprint.py website finish SITE --site-url URL
                                            its sitemaps and llms.txt, for another generator
    python3 blueprint.py coach ...          how to fix a failed check, in one comment (the PR coach)
    python3 blueprint.py fix run            fix what a command can fix of the checks (the fix bot)

Run it in the root of a repository made from the blueprint, with the GitHub CLI `gh`
signed in as an administrator. It needs Python 3.12 and nothing else. It never reads,
prints or sets the value of a secret: it only says which secrets are missing and how
to set them. https://github.com/Dennis-Otto/repo-blueprint
"""
