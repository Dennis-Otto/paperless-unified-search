"""The hooks of the documentation website, which the blueprint keeps current.

.github/mkdocs-blueprint.yml names this file under hooks. A project with hooks of
its own lists this file there too, since its list replaces that of the blueprint.
https://github.com/Dennis-Otto/repo-blueprint
"""

from __future__ import annotations

import faulthandler
import hashlib
import html
import importlib.util
import json
import logging
import posixpath
import re
import shutil
import sys
import time
import tomllib
from collections import Counter
from collections.abc import Callable
from concurrent.futures import Future, ThreadPoolExecutor
from pathlib import Path
from types import ModuleType
from typing import TYPE_CHECKING, Any, NamedTuple
from urllib.parse import urljoin, urlparse, urlsplit

import yaml

log = logging.getLogger("mkdocs.hooks.blueprint")


def code_of(names: tuple[str, ...], module: str) -> ModuleType | None:
    """The code of blueprint.py in the first file of names, by its path from this
    file, loaded as module, which needs nothing but Python; None without the file."""
    here = Path(__file__).resolve().parent
    path = next((here / name for name in names if (here / name).is_file()), None)
    if path is None:
        return None
    spec = importlib.util.spec_from_file_location(module, path.resolve())
    # A file of Python always has a spec, with its loader.
    assert spec is not None
    assert spec.loader is not None
    code = importlib.util.module_from_spec(spec)
    sys.modules[spec.name] = code
    spec.loader.exec_module(code)
    return code


# The steps of the website that need no generator (decision 0166): the page of the
# automation before the build, and the sitemaps and the map of the website after
# it. blueprint/website.py holds them, beside this file in a repository made from
# the blueprint, and at the root of the blueprint itself; the hooks hand them what
# MkDocs knows, so that a build with another generator can take the same steps.
WEBSITE_CODE = ("blueprint/website.py", "../blueprint/website.py")
if TYPE_CHECKING:
    from blueprint import website
else:
    website = code_of(WEBSITE_CODE, "blueprint_website")
    if website is None:
        raise ImportError(
            "The hooks of the website need blueprint/website.py beside "
            ".github/mkdocs_blueprint.py, which copier update brings with them."
        )

# The plugins of Material that download from other servers while the website is
# built: privacy the fonts and scripts that the pages use, social the fonts of the
# preview cards.
DOWNLOADING = ("material/privacy", "material/social")
# How often a download is tried before the plugin gets its error.
ATTEMPTS = 3
# The seconds that an attempt waits for the connection and then for each next part
# of the file, when the plugin names no time limit itself: the social plugin names
# none, so a server that stops answering would hold the build until the CI ends it.
TIMEOUT = (10, 30)
# The seconds after which a build of the website prints the stack of every thread,
# well before the end of the five minutes of its step, which leaves no trace of where
# it stood. It goes on: a big website may just need that long.
STACKS_AFTER = 4 * 60
# The stylesheet and the script of every website: the path where the website serves
# each, and the file beside this one that holds it.
ASSETS = {
    "assets/stylesheets/blueprint.css": "mkdocs-blueprint.css",
    "assets/javascripts/blueprint.js": "mkdocs-blueprint.js",
}
STYLESHEET, SCRIPT = ASSETS
# The fonts of every website, Roboto and Roboto Mono, which Material would load with
# the stylesheet of Google Fonts, which may change at any time: theme.font of
# .github/mkdocs-blueprint.yml turns that off, and the website serves the copy of it
# beside this file, before the stylesheet of the blueprint. A project that names
# fonts of its own in theme.font gets those from Google Fonts, as Material loads them.
FONTS = "assets/stylesheets/blueprint-fonts.css"
FONTS_FILE = "mkdocs-blueprint-fonts.css"
# The files of other servers that every website serves, in the file beside this one:
# the release of Mermaid and the fonts, each with its sha256, which the hook checks
# on every download of the privacy plugin and of its own, and on every copy of one
# in the cache, so that a build fails on a file that differs.
PINS_FILE = "mkdocs-blueprint-pins.toml"
PINNED: dict[str, Any] = tomllib.loads(
    (Path(__file__).resolve().parent / PINS_FILE).read_text(encoding="utf-8")
)
# The Mermaid that draws a ```mermaid block of a project's page, which the website
# still draws live; a diagram that the pages show as its pictures needs none.
# Material asks unpkg.com for the newest release of a major version, which the
# privacy plugin downloads in every build, so that two builds of the same commit
# could draw the diagrams differently.
# The website loads the release of PINNED instead, which Renovate keeps current
# within the major version that Material loads, and only when a page has a
# ```mermaid block: the hook downloads it after the pages, not the privacy plugin.
MERMAID = (
    f"https://unpkg.com/mermaid@{PINNED['mermaid']['version']}/dist/mermaid.min.js"
)
SHA256: dict[str, str] = {MERMAID: PINNED["mermaid"]["sha256"], **PINNED["fonts"]}
FLOATING = re.compile(
    r"https://unpkg\.com/mermaid@(?P<major>\d+)/dist/mermaid\.min\.js"
)
# The script of Material, which loads Mermaid.
BUNDLE = re.compile(r"assets/javascripts/bundle\.\w+\.min\.js")

# The pages that a website in several languages, and any other, keeps out of the
# search and out of search engines: the template of a decision record, which is
# there to be copied, and a page with robots: noindex in its front matter. A page
# that a further language shows in the default one, untranslated, is the same page
# as that one, which search engines list and the search finds instead.
TEMPLATES = ("decisions/0000-template.md",)
# The front matter of a page as MkDocs looks for it, which it takes away from the
# Markdown once it reads it as a mapping of YAML. When it can't, MkDocs keeps it as
# Markdown without a word: its last line of dashes makes the rest a heading of the
# page. Zensical refuses to build such a page (decision 0160).
FRONT_MATTER = re.compile(r"\A-{3}[ \t]*\n.*?\n(?:\.{3}|-{3})[ \t]*\n", re.S)
# The names of the switch between light and dark in a further language, for those
# of the palette of .github/mkdocs-blueprint.yml.
TOGGLES = {
    "de": {
        "Switch to light mode": "Zum hellen Farbschema wechseln",
        "Switch to dark mode": "Zum dunklen Farbschema wechseln",
        "Switch to the scheme of the system": "Zum Farbschema des Systems wechseln",
    },
    "es": {
        "Switch to light mode": "Cambiar al tema claro",
        "Switch to dark mode": "Cambiar al tema oscuro",
        "Switch to the scheme of the system": "Cambiar al tema del sistema",
    },
    "fr": {
        "Switch to light mode": "Passer au thème clair",
        "Switch to dark mode": "Passer au thème sombre",
        "Switch to the scheme of the system": "Passer au thème du système",
    },
    "nl": {
        "Switch to light mode": "Naar het lichte thema",
        "Switch to dark mode": "Naar het donkere thema",
        "Switch to the scheme of the system": "Naar het thema van het systeem",
    },
}
ENGLISH = {
    name: english for names in TOGGLES.values() for english, name in names.items()
}
# What the scripts of Material hold while they ask for the index in the way that
# SEARCH_SCRIPT redirects.
SEARCH_REQUEST = ("XMLHttpRequest", "search_index.json")
# A line of a page that includes a file of the repository, --8<-- "README.md", or a
# part of one, "README.md:loop"; a line --8<-- alone starts and ends a block with
# one file on each line.
SNIPPET = re.compile(
    r"[ \t]*-+8<-+[ \t]*(?:(?P<quote>[\"'])(?P<name>.+?)(?P=quote))?[ \t]*"
)


class Retrying:
    """The requests of a plugin, whose get tries a download again, after a second
    and then two, when the network or the server fails, and gives up on an attempt
    after TIMEOUT unless the plugin names its own time limit. With checked, a file
    that PINNED names must have its sha256, or get raises Mismatch, which the plugin
    takes for a download that failed."""

    def __init__(self, requests: Any, *, checked: bool = False) -> None:
        self.requests = requests
        self.checked = checked

    def __getattr__(self, name: str) -> Any:
        return getattr(self.requests, name)

    def get(self, url: str, **kwargs: Any) -> Any:
        response = self.tried(url, **kwargs)
        if self.checked:
            check(url, response)
        return response

    def tried(self, url: str, **kwargs: Any) -> Any:
        kwargs.setdefault("timeout", TIMEOUT)
        transient = (self.requests.ConnectionError, self.requests.Timeout)
        for attempt in range(1, ATTEMPTS):
            try:
                response = self.requests.get(url, **kwargs)
            except transient:
                pass
            else:
                if response.status_code < 500:
                    return response
            time.sleep(attempt)
        return self.requests.get(url, **kwargs)


class Mismatch(Exception):
    """A download whose sha256 differs from the one that PINNED names."""


def check(url: str, response: Any) -> None:
    """Fail on a file that PINNED names, as the server sent it, with another sha256:
    the error fails every build, and a strict one fails on the warning of the plugin
    that gets the Mismatch too."""
    expected = SHA256.get(url)
    if expected is None or response.status_code != 200:
        return
    found = hashlib.sha256(response.content).hexdigest()
    if found != expected:
        message = (
            f"{url} has the sha256 {found}, and .github/{PINS_FILE} pins "
            f"{expected}: the website serves no file that differs from its pin. A new "
            "release of Mermaid gets its sha256 from python3 pins.py of the blueprint, "
            "and a font that changed under its address is no longer the one pinned."
        )
        log.error(message)
        raise Mismatch(message)


def unchecked(cache: Path) -> None:
    """Remove every copy in the cache of a download of the privacy plugin that PINNED
    names and that differs from its sha256, such as one from a cache of the time
    before the hook checked it: the plugin never downloads a file again that it has,
    so this one would reach the website unchecked. The plugin downloads it anew."""
    for url, expected in SHA256.items():
        address = urlsplit(url)
        copy = cache / address.netloc / address.path.lstrip("/")
        if copy.is_file() and sha256(copy) != expected:
            log.info(
                f"Downloading {url} again: its copy in {cache} isn't the pinned one"
            )
            copy.unlink()


def sha256(path: Path) -> str:
    """The sha256 of the file at path."""
    return hashlib.sha256(path.read_bytes()).hexdigest()


def fetching(config: Any) -> Any | None:
    """The privacy plugin, when it downloads the files of other servers that the
    pages name and serves them with the website, as it does by default; else None."""
    plugin = config.plugins.get("material/privacy")
    options = getattr(plugin, "config", None)
    if options is None or not all(
        getattr(options, name, True) for name in ("enabled", "assets", "assets_fetch")
    ):
        return None
    return plugin


def downloads(privacy: Any) -> Path:
    """The folder of the privacy plugin's cache with the files of other servers, one
    folder for each server, as the website serves them in its own folder."""
    return Path(privacy.config.cache_dir, privacy.config.assets_fetch_dir)


def served(privacy: Any) -> str:
    """The path where the website serves MERMAID, where the privacy plugin would."""
    address = urlsplit(MERMAID)
    return f"{privacy.config.assets_fetch_dir}/{address.netloc}{address.path}"


class Layers(dict[str, Any]):
    """The jobs that draw the layers of the preview cards, in the social plugin of
    Material, whose job also finishes the placeholder that it replaces.

    To start each layer once, a thread of the plugin puts an empty Future under the
    key of the layer with setdefault, and replaces it with the job when submit has
    started it. A card with the same layer that asks in between gets the placeholder,
    which nothing ever finishes: it waits without end, the build for that card, and
    its step until the CI ends it, with no error and no line in the log. Starting a
    job can start a thread, which lets the other threads run just then.

    When a version of Material gives the jobs another name, on_config warns, which
    fails a strict build: then look whether Material fixed this, and change or remove
    this class. Decision 0089 of the blueprint tells how this was found.
    """

    def __setitem__(self, key: str, job: Any) -> None:
        placeholder = self.get(key)
        super().__setitem__(key, job)
        if placeholder is not None:
            job.add_done_callback(lambda done: self.finish(placeholder, done))

    @staticmethod
    def finish(placeholder: Any, job: Any) -> None:
        """Give whoever waits for the placeholder the outcome of the job."""
        if job.cancelled():
            placeholder.cancel()
        elif (error := job.exception()) is not None:
            placeholder.set_exception(error)
        else:
            placeholder.set_result(job.result())


def watch_the_layers(social: Any) -> None:
    """Give the social plugin the jobs of Layers, or say what to do when it has none."""
    jobs = getattr(social, "card_layer_pool_jobs", None)
    if jobs is None:
        log.warning(
            "Material no longer keeps the jobs of the social plugin in "
            "card_layer_pool_jobs: look whether it closed the gap of decision 0089 of "
            "the blueprint, and change or remove Layers in .github/mkdocs_blueprint.py."
        )
    elif not isinstance(jobs, Layers):
        social.card_layer_pool_jobs = Layers(jobs)


def on_startup(command: str, dirty: bool) -> None:
    """Print where every thread stands when a build takes nearly as long as its step
    may, for the next hang: a log that ends with the last download says nothing about
    what came after it. A preview runs for as long as its author writes."""
    if command != "serve":
        faulthandler.dump_traceback_later(STACKS_AFTER)


def on_config(config: Any) -> None:
    """Let the plugins of Material try a download again before they give up, give
    every page the stylesheet and the script of the blueprint, the links to the
    owner in the footer and the version of the latest release in the header, and
    put the page of the automation into the menu.

    The plugins try every file once: the privacy plugin warns when a font of Google
    Fonts doesn't come within 5 seconds, which fails a strict build, and the social
    plugin fails on any error of the network and waits without end for a server that
    stopped answering, or for a layer of its card that another card just starts, as
    Layers says. The privacy plugin gets the files that PINNED names only with their
    sha256, also from its cache. The stylesheet and the script come
    before those of the project, whose extra_css replaces the list of the blueprint
    and whose rules win over them, and the fonts before the stylesheet, unless the
    project names fonts of its own. The menu of mkdocs.yml belongs to the project, so
    the page comes after the security design there, unless the menu names it.
    """
    for name in DOWNLOADING:
        plugin = config.plugins.get(name)
        if plugin is None:
            continue
        module: Any = sys.modules[type(plugin).__module__]
        if not isinstance(module.requests, Retrying):
            module.requests = Retrying(
                module.requests, checked=name == "material/privacy"
            )
    privacy = fetching(config)
    if privacy is not None:
        unchecked(downloads(privacy))
    social = config.plugins.get("material/social")
    if social is not None:
        watch_the_layers(social)
    for path, listed in (
        (STYLESHEET, config.extra_css),
        (SCRIPT, config.extra_javascript),
    ):
        if path not in map(str, listed):
            listed.insert(0, path)
    if config.theme.get("font") is False and FONTS not in map(str, config.extra_css):
        config.extra_css.insert(0, FONTS)
    found = languages(config)
    if found is not None:
        name_the_toggles(config.theme, found.current)
    link_the_owner(config, found)
    # The link to the repository shows its version; one to the profile of the
    # owner, as on a personal website, shows none of the website's.
    root = Path(config.config_file_path).parent
    repository = urlparse(config.repo_url or "").path.strip("/").count("/") == 1
    BUILT.version = website.newest_release(root) if repository else ""
    if (
        isinstance(config.nav, list)
        and automated(config) is not None
        and not website.listed_in(config.nav, website.AUTOMATION)
    ):
        website.add_to_menu(config.nav, website.AUTOMATION)


class Languages(NamedTuple):
    """The languages of a website in several: the default one, the further ones that
    the i18n plugin builds, and the one that it builds now."""

    default: str
    further: tuple[str, ...]
    current: str

    def of(self, location: str) -> str:
        """The language of a page by its path on the website: a further one for
        de/guide.html, and for homedarts-for-autodarts/de/games.html, a page of a
        project website that the website of its owner adds to its search; the
        default one for every other page."""
        parts = location.split("/")
        if parts[0] in self.further:
            return parts[0]
        if len(parts) > 2 and parts[1] in self.further:
            return parts[1]
        return self.default

    def versions(self, location: str, language: str) -> tuple[str, ...]:
        """The paths where the version in language of the page of the default
        language at location would be: de/guide.html for guide.html, and also
        homedarts-for-autodarts/de/games.html for
        homedarts-for-autodarts/games.html."""
        head, slash, rest = location.partition("/")
        nested = (f"{head}/{language}/{rest}",) if slash else ()
        return (f"{language}/{location}", *nested)


def languages(config: Any) -> Languages | None:
    """The languages of the website, or None for a website in one language."""
    plugin = config.plugins.get("i18n")
    if plugin is None:
        return None
    default = ""
    further = []
    for language in plugin.config.languages:
        if language.default:
            default = language.locale
        elif language.build:
            further.append(language.locale)
    if not further:
        return None
    return Languages(default, tuple(further), plugin.current_language or default)


def name_the_toggles(theme: Any, language: str) -> None:
    """Name the switch between light and dark in the language of the build.

    The palette of .github/mkdocs-blueprint.yml names it in English, which the
    German pages showed as well. The i18n plugin sets the palette of a language
    from its theme in mkdocs.yml afterwards, so a name there wins over these.
    """
    palette = theme.get("palette")
    for option in palette if isinstance(palette, list) else []:
        toggle = option.get("toggle") or {}
        if "name" in toggle:
            english = ENGLISH.get(toggle["name"], toggle["name"])
            toggle["name"] = TOGGLES.get(language, {}).get(english, english)


# ------------------------------------------------- the header and the footer of a page

# The links in the footer of every page, which lead to the owner of the repository:
# their profile on GitHub, their own website with all of their projects, for a
# website under it, such as https://owner.github.io/demo/ under
# https://owner.github.io/, and GitHub Sponsors, when .github/FUNDING.yml names an
# account there, as the sponsor button of the repository does. Their names, which
# a screen reader reads and a pointer shows, in each language that has words here;
# every other one takes the English ones.
FUNDING = ".github/FUNDING.yml"
ACCOUNT = re.compile(r"[A-Za-z0-9](?:[A-Za-z0-9-]*[A-Za-z0-9])?")
OWNER_LINKS = {
    "en": {
        "profile": "{owner} on GitHub",
        "projects": "All projects of {owner}",
        "sponsor": "Sponsor {account}",
    },
    "de": {
        "profile": "{owner} auf GitHub",
        "projects": "Alle Projekte von {owner}",
        "sponsor": "{account} sponsern",
    },
    "es": {
        "profile": "{owner} en GitHub",
        "projects": "Todos los proyectos de {owner}",
        "sponsor": "Patrocinar a {account}",
    },
    "fr": {
        "profile": "{owner} sur GitHub",
        "projects": "Tous les projets de {owner}",
        "sponsor": "Soutenir {account}",
    },
    "nl": {
        "profile": "{owner} op GitHub",
        "projects": "Alle projecten van {owner}",
        "sponsor": "{account} sponsoren",
    },
}


def link_the_owner(config: Any, found: Languages | None) -> None:
    """Give the footer of every page the links to the owner of the repository, in
    the language of the build.

    A list extra.social of mkdocs.yml, also an empty one, takes their place, since
    INHERIT replaces every list. The i18n plugin builds every further language with
    the configuration of the build before, so a list that the hooks gave it before
    is theirs to name anew.
    """
    social = config.extra.get("social")
    if social is not None and social != BUILT.social:
        return
    language = found.current if found else str(config.theme.get("language"))
    BUILT.social = owner_links(config, OWNER_LINKS.get(language, OWNER_LINKS["en"]))
    if BUILT.social:
        config.extra["social"] = BUILT.social


def owner_links(config: Any, names: dict[str, str]) -> list[dict[str, str]]:
    """The links to the owner, with their names: none for a website whose
    repository is not on GitHub."""
    owner = owner_of(config)
    if not owner:
        return []
    links = [
        {
            "icon": "fontawesome/brands/github",
            "link": f"https://github.com/{owner}",
            "name": names["profile"].format(owner=owner),
        }
    ]
    hub = f"{owner.lower()}.github.io"
    address = urlparse(config.site_url or "")
    if address.netloc.lower() == hub and address.path.strip("/"):
        links.append(
            {
                "icon": "material/view-grid-outline",
                "link": f"https://{hub}/",
                "name": names["projects"].format(owner=owner),
            }
        )
    account = sponsored(Path(config.config_file_path).parent / FUNDING)
    if account:
        links.append(
            {
                "icon": "octicons/heart-16",
                "link": f"https://github.com/sponsors/{account}",
                "name": names["sponsor"].format(account=account),
            }
        )
    return links


def owner_of(config: Any) -> str:
    """The owner of the website's repository on GitHub, from repo_url, also the
    profile of the owner on a personal website, or from an absolute edit_uri; ""
    for a repository elsewhere."""
    for value in (config.repo_url, config.edit_uri):
        address = urlparse(value or "")
        owner = address.path.strip("/").partition("/")[0]
        if (
            address.scheme in ("http", "https")
            and address.netloc == "github.com"
            and owner
        ):
            return owner
    return ""


def sponsored(path: Path) -> str:
    """The first account of GitHub Sponsors that the FUNDING.yml at path names, or
    "" when it names none or can't be read."""
    # One except for each, as a tuple of them would read differently to Ruff for
    # Python 3.14, which a Home Assistant project targets, than for Python 3.12.
    try:
        text = path.read_text(encoding="utf-8")
    except OSError:
        return ""
    try:
        funding = yaml.safe_load(text)
    except yaml.YAMLError:
        return ""
    accounts = funding.get("github") if isinstance(funding, dict) else None
    if not isinstance(accounts, list):
        accounts = [accounts]
    first = accounts[0] if accounts else None
    return first if isinstance(first, str) and ACCOUNT.fullmatch(first) else ""


def on_files(files: Any, config: Any) -> Any:
    """Serve the stylesheet, the fonts and the script of the blueprint and the preview
    of the repository, pin Mermaid, and add the page of the automation.

    They are files beside this one, which the i18n plugin leaves in place as files
    of the theme; the privacy plugin, which runs after this hook, downloads the fonts
    that the stylesheet of the fonts names. The script of Material that loads Mermaid
    comes from a copy in .cache/ that names the release of MERMAID, as the website
    serves it when the privacy plugin downloads for it: on_post_build then downloads
    it once a page has a ```mermaid block, and a website without an address, whose
    script can't name the full address of its copy, loads it on every page, as the
    privacy plugin does. The page of the automation, and
    its German version on a website in German, are files of docs/ that the folder
    doesn't hold: the i18n plugin, which runs after this hook too, takes them for
    pages of their languages, and on_nav gives them their text.
    """
    here = Path(__file__).resolve().parent
    kind = type(next(iter(files)))
    privacy = fetching(config)
    address = MERMAID
    if privacy is not None:
        address = served(privacy)
        if config.site_url:
            address = urljoin(config.site_url, address)
        else:
            BUILT.mermaid = True
            if address not in map(str, config.extra_javascript):
                config.extra_javascript.append(address)
    for file in files:
        if BUNDLE.fullmatch(file.src_uri) and file.abs_src_path:
            pin(file, Path(config.docs_dir).parent / ".cache/plugin/blueprint", address)
    assets = dict(ASSETS)
    if FONTS in map(str, config.extra_css):
        assets[FONTS] = FONTS_FILE
    for destination, name in assets.items():
        files.append(
            kind(
                name,
                str(here),
                config.site_dir,
                config.use_directory_urls,
                dest_uri=destination,
            )
        )
    root = Path(config.config_file_path).parent
    preview = root / website.PREVIEW
    BUILT.preview = website.size(str(preview)) if preview.is_file() else None
    if BUILT.preview is not None:
        # From its folder: MkDocs leaves out a file whose path starts with a dot.
        files.append(
            kind(
                preview.name,
                str(preview.parent),
                config.site_dir,
                config.use_directory_urls,
                dest_uri=website.SERVED_PREVIEW,
            )
        )
    folder = automated(config)
    BUILT.pages = {} if folder is None else automation_pages(folder, config)
    for path in BUILT.pages:
        files.append(
            kind(path, config.docs_dir, config.site_dir, config.use_directory_urls)
        )
    for picture in BUILT.pictures:
        files.append(
            kind(
                picture.name,
                str(picture.parent),
                config.site_dir,
                config.use_directory_urls,
                dest_uri=f"{website.SERVED}/{picture.name}",
            )
        )
    return files


def pin(file: Any, cache: Path, address: str) -> None:
    """Point the script of Material at a copy of it that loads MERMAID from address.

    A Material that loads another major version of Mermaid, or no longer from
    unpkg.com, warns, which fails a strict build, so that MERMAID follows it.
    """
    script = Path(file.abs_src_path).read_text(encoding="utf-8")
    found = FLOATING.search(script)
    if found is None:
        log.warning(
            "Material no longer loads Mermaid from unpkg.com, so the website can't "
            "pin it: change MERMAID in .github/mkdocs_blueprint.py to follow it."
        )
        return
    major = MERMAID.split("@")[1].split(".")[0]
    if found["major"] != major:
        log.warning(
            f"Material loads Mermaid {found['major']}, and the website pins {MERMAID}: "
            f"change the version of mermaid in .github/{PINS_FILE} to a release of "
            f"Mermaid {found['major']}, and run python3 pins.py of the blueprint."
        )
        return
    copy = cache / file.src_uri
    copy.parent.mkdir(parents=True, exist_ok=True)
    copy.write_text(
        FLOATING.sub(lambda _: address, script), encoding="utf-8", newline=""
    )
    file.abs_src_path = str(copy)


# The changelog that a page includes, and the folder beside it with the fragments, in
# which pull requests describe their changes until a release takes them in.
CHANGELOG = "CHANGELOG.md"
FRAGMENTS = "changelog.d"
# The code of blueprint.py that reads the changelog and its fragments, by its path
# from this file: beside it in a repository made from the blueprint, and at the root
# of the blueprint itself.
CHANGELOG_CODE = ("blueprint/changelog.py", "../blueprint/changelog.py")
# The index of the records of decisions, whose rows the release writes, and the code
# of blueprint.py that writes them, found as that of the changelog.
DECISIONS_INDEX = "decisions/README.md"
DECISIONS_CODE = ("blueprint/decisions.py", "../blueprint/decisions.py")


class Menu(NamedTuple):
    """What the build of a language gives the map of the website: the name and the
    description of the website in that language, and its menu, whose pages have
    their titles and descriptions once MkDocs has read them."""

    name: str
    summary: str | None
    nav: Any


class Built:
    """What the builds of every language found, for the steps after the last one:
    the paths of the pages that a further language shows untranslated, such as
    de/roadmap.html, and the addresses of the pages that no search engine lists;
    the pages that the hooks write, such as the page of the automation, with
    the text of each by its path in docs/, the files that they are made of and the
    pictures beside this file that they show; the pictures of each page that
    on_page_content left, by its path on the website, each by the name of its file;
    the links in the footer that the hooks gave the build before, None until they
    did; the version of the latest release, which the header shows; and the menu of
    each language, for the map of the website; and the width and the height of the
    preview of the repository that the website serves, None without one.

    The i18n plugin builds every further language within the build of the default
    one, and MkDocs loads the hooks anew for each build of mkdocs serve.
    """

    def __init__(self) -> None:
        self.untranslated: set[str] = set()
        self.unlisted: set[str] = set()
        self.pages: dict[str, str] = {}
        self.sources: list[Path] = []
        self.pictures: list[Path] = []
        self.images: dict[str, list[str]] = {}
        self.social: list[dict[str, str]] | None = None
        self.version = ""
        self.menus: dict[str, Menu] = {}
        self.preview: tuple[int, int] | None = None
        # Whether the website serves MERMAID: a page has a ```mermaid block.
        self.mermaid = False
        # Each WebP that a page shows, by its path, with the path of its PNG: two PNGs
        # with the same bytes have the same one.
        self.copies: dict[Path, tuple[str, Future[None]]] = {}


BUILT = Built()

# The WebP that the pages show in place of a PNG, made beside the build, since it waits
# for none of them before the end: homedarts has 346 pictures, which take a minute one
# after the other. The cache keeps each by the digest of its PNG, so that a build makes
# only those of new pictures.
COPIES = Path(".cache/plugin/blueprint/pictures")
WORKERS = ThreadPoolExecutor(max_workers=4, thread_name_prefix="webp")


def copied(root: Path) -> Callable[[str], str | None] | None:
    """What makes the WebP of a PNG, for the website whose repository is at root, or
    None without Pillow, which the preview cards of Material need as well."""
    if importlib.util.find_spec("PIL") is None:
        return None

    def copy(source: str) -> str | None:
        made = website.copy_of(source, root / COPIES)
        if made is None:
            return None
        if made not in BUILT.copies:
            job = WORKERS.submit(website.make_copy, source, made)
            BUILT.copies[made] = (source, job)
        return str(made)

    return copy


def on_env(env: Any, config: Any, files: Any) -> None:
    """Wait for the WebP of every PNG that the pages of this language show, which
    MkDocs copies to the website next."""
    for source, job in BUILT.copies.values():
        error = job.exception()
        if error is not None:
            log.warning(f"Couldn't make the WebP of {source}: {error}")


def untranslated(page: Any, config: Any) -> bool:
    """Whether a further language shows this page in the default one: the i18n
    plugin builds it from the file of the default language."""
    found = languages(config)
    if found is None:
        return False
    return bool(getattr(page.file, "locale", found.current) != found.current)


def unlisted(page: Any, config: Any) -> bool:
    """Whether the search and search engines leave the page out: the template of a
    decision record, a page with robots: noindex in its front matter, and a page
    that a further language shows untranslated."""
    robots = str(page.meta.get("robots", "")).lower()
    return (
        page.file.src_uri in TEMPLATES
        or "noindex" in robots
        or untranslated(page, config)
    )


def on_page_markdown(markdown: str, page: Any, config: Any, files: Any) -> str:
    """Leave the pages that nobody looks for out of the search, date a page by the
    newest of its files, and warn, which stops the strict build, about front matter
    that MkDocs couldn't read.

    It runs after the plugin git-revision-date-localized, which dates the page by
    its own file, and before the search plugin, which reads the front matter.
    """
    if FRONT_MATTER.match(markdown):
        log.warning(
            "The front matter of %s is no mapping of YAML, so MkDocs shows it as text "
            "at the top of the page and Zensical doesn't build the page at all "
            "(decision 0160): put a value with a colon and a space, or with # after "
            "a space, in quotes, such as description: 'Why: the reason'.",
            page.file.src_uri,
        )
    if unlisted(page, config):
        page.meta["search"] = {**(page.meta.get("search") or {}), "exclude": True}
        BUILT.unlisted.add(page.canonical_url)
        if untranslated(page, config):
            BUILT.untranslated.add(page.url)
    elif (boost := website.worth(page.file.src_uri)) is not None:
        # The front matter of the page wins, such as search: boost: 1 for a changelog
        # that counts as any other page.
        page.meta["search"] = {"boost": boost, **(page.meta.get("search") or {})}
    if config.plugins.get("material/social") and page.file.dest_uri in homes(config):
        # The preview card of a home page took its title from the menu: Home. The
        # social plugin draws it after this hook.
        social = page.meta.setdefault("social", {})
        social.setdefault("cards_layout_options", {}).setdefault(
            "title", config.site_name
        )
    redate(markdown, page, config)
    # The sitemap tells search engines when a page changed last; MkDocs gives it the
    # date of the build.
    changed = page.meta.get("git_revision_date_localized_raw_iso_date")
    if changed:
        page.update_date = changed
    return with_decisions(with_fragments(markdown, config), page)


# After the plugin git-revision-date-localized.
on_page_markdown.mkdocs_priority = -10  # type: ignore[attr-defined]


def redate(markdown: str, page: Any, config: Any) -> None:
    """Date a page that includes files of the repository by the newest of them, a
    page that the hooks write by the newest of the files that it is made of, and an
    untranslated page in the language of its menu.

    The guide includes README.md, and the changelog CHANGELOG.md, with a line
    --8<--, so their own files hardly ever change, and the plugin dated them by
    those: the changelog showed the date of its first release. A page that the
    hooks write has no file of its own, and the plugin dated it by the build. The
    plugin writes the date in the language of the file, which for an untranslated
    page is not that of the words around it, such as "Letzte Aktualisierung".
    """
    plugin = config.plugins.get("git-revision-date-localized")
    if plugin is None or "git_revision_date_localized" not in page.meta:
        return
    paths = included(markdown, snippet_bases(config))
    # The changelog shows the fragments beside it too.
    paths += [
        fragment
        for path in paths
        if path.name == CHANGELOG
        for fragment in sorted((path.parent / FRAGMENTS).glob("[!.]*.md"))
    ]
    own = [Path(page.file.abs_src_path)] if page.file.abs_src_path else []
    if not own and page.file.src_uri in BUILT.pages:
        paths += BUILT.sources
    found = languages(config)
    copy = untranslated(page, config)
    if not paths and not (copy and own):
        return
    newest = max(
        (
            plugin.util.get_git_commit_timestamp(path=str(path), is_first_commit=False)
            for path in [*own, *paths]
        ),
        key=lambda commit: commit[1],
    )
    locale = found.current if found and copy else plugin._get_locale(page)
    plugin._render_date(markdown, page, locale, "git_revision_date_localized", *newest)


def snippet_bases(config: Any) -> list[Path]:
    """The folders in which a line --8<-- finds its file, as the extension
    pymdownx.snippets reads them from its base_path: the root of the repository, unless
    the configuration names others."""
    root = Path(config.config_file_path).parent
    bases = config.mdx_configs.get("pymdownx.snippets", {}).get("base_path", ".")
    return [root / base for base in ([bases] if isinstance(bases, str) else bases)]


def with_fragments(markdown: str, config: Any) -> str:
    """The markdown with the fragments of the changelog under Unreleased.

    A line --8<-- that includes CHANGELOG.md, whose folder has fragments in
    changelog.d/, takes in its place the changelog as the next release will have it:
    the entries of the fragments joined to the text of Unreleased, each kind of change
    under one heading, as the release bot groups them with blueprint.py. Before, the
    website showed only the text of Unreleased until a release, which pull requests
    no longer write. A changelog without fragments stays a line --8<--, and so does a
    part of one, such as CHANGELOG.md:10:20, and every changelog when no blueprint.py
    is beside this file.
    """
    if CHANGELOG not in markdown:
        return markdown
    code = changelog_code()
    if code is None:
        return markdown
    bases = snippet_bases(config)
    lines = []
    for line in markdown.splitlines(keepends=True):
        match = SNIPPET.fullmatch(line.rstrip("\r\n"))
        name = match["name"] if match else None
        path = next(
            (base / name for base in bases if name and (base / name).is_file()), None
        )
        text = (
            path.read_text(encoding="utf-8") if path and path.name == CHANGELOG else ""
        )
        folded = (
            code.with_fragments(text, code.read_fragments(path.parent / FRAGMENTS))
            if path and text
            else text
        )
        if folded == text:
            lines.append(line)
            continue
        # A line indented in a list includes the file indented as well.
        indent = line[: len(line) - len(line.lstrip(" \t"))]
        lines += [
            indent + part if part.strip() else part
            for part in folded.splitlines(keepends=True)
        ]
    return "".join(lines)


def with_decisions(markdown: str, page: Any) -> str:
    """The markdown of the index of the records of decisions as the next release will
    write it: with the row of each record that pull requests added since the last
    one, which leave the index alone, and the status of each record (decision 1033).
    Every other page stays as it is, and so does the index when no blueprint.py is
    beside this file."""
    if page.file.src_uri != DECISIONS_INDEX:
        return markdown
    code = decisions_code()
    if code is None:
        return markdown
    folder = Path(page.file.abs_src_path).parent
    names = sorted(path.name for path in folder.iterdir() if path.is_file())
    return str(
        code.fixed(
            markdown,
            names,
            lambda name: (folder / name).read_text(encoding="utf-8"),
            complete=True,
        )
    )


def decisions_code() -> ModuleType | None:
    """blueprint/decisions.py, the code of blueprint.py that writes the index of the
    records of decisions as the release does, loaded from its file; None without
    it."""
    return code_of(DECISIONS_CODE, "blueprint_decisions")


def changelog_code() -> ModuleType | None:
    """blueprint/changelog.py, the code of blueprint.py that reads the changelog and its
    fragments as the release bot does, loaded from its file, which needs nothing but
    Python; None without the file."""
    return code_of(CHANGELOG_CODE, "blueprint_changelog")


def included(
    markdown: str, bases: list[Path], seen: set[Path] | None = None
) -> list[Path]:
    """The files that the lines --8<-- of markdown include, and those that they
    include in turn, each found in the first folder of bases that has it, as the
    extension pymdownx.snippets finds them. A part of a file, README.md:loop, is
    that file; an address or a file that is missing is none."""
    seen = set() if seen is None else seen
    names = []
    block = False
    for line in markdown.splitlines():
        match = SNIPPET.fullmatch(line)
        if match and match["name"]:
            names.append(match["name"])
        elif match:
            block = not block
        elif block and line.strip() and not line.lstrip().startswith(";"):
            names.append(line.strip())
    found = []
    for name in names:
        candidates = (base / name.split(":")[0] for base in bases)
        path = next((path for path in candidates if path.is_file()), None)
        if path is not None and path not in seen:
            seen.add(path)
            found.append(path)
            found += included(path.read_text(encoding="utf-8"), bases, seen)
    return found


def configured_root(config: Any) -> Path | None:
    """The folder of mkdocs.yml, None for a configuration that doesn't name it."""
    path = getattr(config, "config_file_path", None)
    return Path(path).parent if path else None


def on_page_content(html_text: str, page: Any, config: Any, files: Any) -> str:
    """Fit a page to the website: the diagrams of its ```mermaid blocks, which the
    search leaves out, the pictures that it shows from main of its own repository
    from the checkout, pictures that follow the scheme the reader picks, such as
    those of its diagrams, videos in place of GIFs,
    pictures that load as the reader comes to them, no badges, a description of its
    own, and the language of an untranslated page.

    The steps are those of fit_content in blueprint/website.py, which takes them
    over the pages of site/ for another generator as well. It runs before the plugin
    glightbox, which then wraps each picture that is left in a link that opens it
    enlarged, among the pictures of the reader's scheme.
    """
    root = configured_root(config)
    where = website.Where(
        posixpath.dirname(page.file.dest_uri),
        posixpath.dirname(page.file.src_uri),
        Path(config.docs_dir).name,
        {file.dest_uri: file.abs_src_path for file in files},
        # A test of a project may pass a configuration without these: no picture
        # then comes from the checkout, as without git.
        website.repository_of(getattr(config, "repo_url", None) or ""),
        root,
        page.file.src_uri,
        lighter=copied(root) if root else None,
    )
    html_text, diagrams = website.fit_content(html_text, where)
    BUILT.mermaid = BUILT.mermaid or diagrams > 0
    for warning in where.warnings:
        log.warning(warning)
    if where.served:
        kind = type(next(iter(files)))
        for target, source in where.served.items():
            file = kind(target, str(root), config.site_dir, config.use_directory_urls)
            file.abs_src_path = source
            files.append(file)
    describe(page, html_text, config)
    found = languages(config)
    if found is not None and untranslated(page, config):
        # The text is in the default language, the menu and the header in that of
        # the page; a screen reader reads each in its own (WCAG 3.1.2).
        html_text = f'<div lang="{found.default}">\n{html_text}\n</div>'
    BUILT.images[page.file.dest_uri] = website.picture_files(html_text)
    return html_text


# Before the plugin glightbox.
on_page_content.mkdocs_priority = 10  # type: ignore[attr-defined]


def describe(page: Any, html_text: str, config: Any) -> None:
    """Give a page the description that search engines and preview cards show, the
    start of its first paragraph, unless its front matter has one; the home page of
    each language keeps that of the website."""
    if page.meta.get("description") or page.file.dest_uri in homes(config):
        return
    description = website.description_of(html_text)
    if description:
        page.meta["description"] = description


def homes(config: Any) -> set[str]:
    """The home pages of the website, one of each language that is built."""
    found = languages(config)
    return {"index.html"} | ({f"{found.current}/index.html"} if found else set())


def on_pre_page(page: Any, config: Any, files: Any) -> Any:
    """Make the address of a folder the canonical address of its index.html, which the
    sitemap, the previews of a shared link and the map of the website take from the
    page that MkDocs has just made."""
    if page.canonical_url:
        page.canonical_url = website.at_folder(page.canonical_url)
    return page


def on_post_page(output: str, page: Any, config: Any) -> str:
    """Give the head of a page what search engines and the search need to know of
    its language: the full addresses of its versions in other languages, a page
    that a further language shows untranslated as a copy of the page of the default
    language, which no search engine lists, and the search in its language, which
    loads once the reader goes to it; and the link to the repository the version of
    the latest release, which the browser of the reader no longer asks GitHub for.
    The pictures that open enlarged hold up nothing, the picture that shows first
    loads beside the stylesheets, and the search has a name.

    It runs after the hooks of a project, such as one that leads the home page to
    the root of the address, and after the privacy plugin.
    """
    found = languages(config)
    if found is not None:
        output = versions(output, page, config, found)
    if config.plugins.get("material/search"):
        folder = posixpath.dirname(page.file.dest_uri)
        language = found.current if found else ""
        output = website.search_in_language(output, folder, language)
    if unlisted(page, config):
        output = output.replace("</head>", f"{website.UNLISTED}</head>", 1)
    if page.file.dest_uri in homes(config) and BUILT.preview and config.site_url:
        address = urljoin(config.site_url, website.SERVED_PREVIEW)
        output = website.previewed(output, address, BUILT.preview)
    kept(output, page)
    output = website.ahead(website.named_search(website.light_lightbox(output)))
    return website.source_facts(output, BUILT.version)


def versions(output: str, page: Any, config: Any, found: Languages) -> str:
    """The page with the full addresses of its versions in other languages, as
    versions of blueprint/website.py names them: the languages that translated the
    page, which the i18n plugin knows, and for a page that a further language shows
    untranslated the address of the page of the default language."""
    alternates = getattr(page.file, "alternates", None) or {}
    translated = {
        language for language, file in alternates.items() if file.locale == language
    }
    copy = None
    if untranslated(page, config):
        default = alternates.get(found.default)
        copy = urljoin(config.site_url or "", default.url) if default else ""
    here = urljoin(config.site_url or "", page.url)
    return website.versions(output, here, translated, found.default, copy)


def kept(output: str, page: Any) -> None:
    """Warn, which fails a strict build, when a plugin took pictures out of the page
    that on_page_content left in it, as glightbox did with selectolax 1.0.0 and
    1.0.1: it moved each picture into the link that opens it enlarged and then
    replaced the picture with that link, which took both out of every page. The
    warning names the files of the pictures that are gone; when a plugin renamed
    one that stayed, as the privacy plugin does with a picture of another server,
    the files among which they are."""
    shown = BUILT.images.pop(page.file.dest_uri, [])
    left = website.picture_files(website.article(output))
    if len(left) < len(shown):
        gone = sorted((Counter(shown) - Counter(left)).elements())
        among = "among " if len(gone) > len(shown) - len(left) else ""
        log.warning(
            f"{page.file.src_uri}: a plugin took {len(shown) - len(left)} of its "
            f"{len(shown)} picture(s) out of the page ({among}{', '.join(gone)}), "
            "such as mkdocs-glightbox with a release of selectolax that it doesn't "
            "work with; the lock of the tools of the website needs another release "
            "of it."
        )


on_post_page.mkdocs_priority = -60  # type: ignore[attr-defined]


def on_post_build(config: Any) -> None:
    """Write the map of the website and the search index of each language, keep the
    pages that no search engine lists out of the sitemap, serve Mermaid once a page
    of any language has a ```mermaid block, and copy the sitemap of a website in
    several languages into every folder of pages.

    The language switch of Material asks for sitemap.xml in the folder of the page in
    each language: decisions/ and de/decisions/ on decisions/0006-beta-channel.html.
    SEARCH_SCRIPT keeps that request back on every page with a search.
    The i18n plugin writes a single sitemap with every language at the root, so every
    other folder that holds a page gets a copy.

    The sitemaps and the map are steps of blueprint/website.py, which need no
    generator: the hook hands them what the build knows, the pages that no search
    engine lists and the menu of each language.
    """
    site = Path(config.site_dir)
    website.unlist_pages(site, BUILT.unlisted)
    write_map(site / website.LLMS_TXT, config)
    if BUILT.mermaid:
        serve_mermaid(config)
    found = languages(config)
    if found is None:
        return
    index = site / website.SEARCH_INDEX
    if index.is_file():
        search_by_language(index, found, BUILT.untranslated)
        search_request(site / "assets/javascripts")
    website.copy_sitemap(site)


def serve_mermaid(config: Any) -> None:
    """Serve MERMAID where the script of Material loads it, from the cache of the
    privacy plugin, where on_config left only the pinned file, or downloaded with the
    requests of the plugin, which check it, into the cache. The build of each language
    writes into the folder of the whole website, so the first build after a page with
    a ```mermaid block serves it for every language, and a later one finds it in the
    cache. A download that fails warns, which fails a strict build, as the privacy
    plugin does."""
    privacy = fetching(config)
    if privacy is None:
        return
    path = served(privacy)
    copy = Path(privacy.config.cache_dir) / path
    if not copy.is_file():
        requests = sys.modules[type(privacy).__module__].requests
        try:
            response = requests.get(MERMAID)
        except (Mismatch, OSError) as error:
            log.warning(f"Couldn't retrieve {MERMAID}: {error}")
            return
        if response.status_code != 200:
            log.warning(
                f"Couldn't retrieve {MERMAID}: the server answered "
                f"{response.status_code}"
            )
            return
        copy.parent.mkdir(parents=True, exist_ok=True)
        copy.write_bytes(response.content)
    target = Path(config.site_dir) / path
    target.parent.mkdir(parents=True, exist_ok=True)
    shutil.copyfile(copy, target)


# After the i18n plugin, which writes the search index of every language with -100,
# and after the hooks of a project that add to it, such as -110.
on_post_build.mkdocs_priority = -120  # type: ignore[attr-defined]


def write_map(path: Path, config: Any) -> None:
    """Write llms.txt, the map of the website for AI assistants, once every language
    has given its menu: the build of the last further language, within that of the
    default one, has all that the map needs.

    A website without an address has no full address for a link. A file that is there
    already stays: the project's own, from docs/llms.txt or from a hook of its own
    that runs before this one, such as the website at the root of an address, whose
    map lists every website there.
    """
    found = languages(config)
    spoken = (found.default, *found.further) if found else ("",)
    if (
        not config.site_url
        or path.exists()
        or any(language not in BUILT.menus for language in spoken)
    ):
        return
    names = {
        language.locale: language.name
        for language in (config.plugins["i18n"].config.languages if found else ())
    }
    further = {language: names[language] for language in spoken[1:]}
    menus = {
        language: website.Menu(menu.name, menu.summary, menu_items(menu.nav.items))
        for language, menu in BUILT.menus.items()
    }
    text = website.map_of_website(menus, spoken[0], further, BUILT.unlisted)
    path.write_text(text, encoding="utf-8", newline="\n")


def menu_items(items: list[Any]) -> tuple[website.Item, ...]:
    """The items of a menu of MkDocs as the map of the website reads them: each page
    with its title, its path on the website, its full address and its description,
    and each section with its items. A link to another site is no page of the
    website."""
    found: list[website.Item] = []
    for item in items:
        if item.is_section:
            found.append(website.Section(item.title, menu_items(item.children)))
        elif item.is_page:
            description = item.meta.get("description") or ""
            found.append(
                website.Entry(item.title, item.url, item.canonical_url, description)
            )
    return tuple(found)


def search_by_language(index: Path, found: Languages, copies: set[str]) -> None:
    """Write the search index of each language beside that of every language.

    The index of a language holds its pages, and in a further language the pages
    of the default one that have no version in it, at the path of copies where the
    website shows them in that language. A section whose page the index lacks gets
    one, with its title: the search showed it under the address .../undefined.
    """
    data = json.loads(index.read_text(encoding="utf-8"))
    docs = []
    pages = {doc["location"] for doc in data["docs"] if "#" not in doc["location"]}
    for doc in data["docs"]:
        page = doc["location"].partition("#")[0]
        if page not in pages:
            docs.append({"location": page, "title": doc["title"], "text": ""})
            pages.add(page)
        docs.append(doc)
    write_index(index, {**data, "docs": docs})
    for language in (found.default, *found.further):
        kept = []
        for doc in docs:
            location = doc["location"]
            page = location.partition("#")[0]
            spoken = found.of(page)
            if spoken == language:
                kept.append(doc)
            elif language != found.default and spoken == found.default:
                there = found.versions(page, language)
                if not pages.intersection(there):
                    shown = there[0] if there[0] in copies else page
                    kept.append({**doc, "location": shown + location[len(page) :]})
        name = website.SEARCH_INDEX.replace(".json", f".{language}.json")
        write_index(index.parent.parent / name, {**data, "docs": kept})


def search_request(scripts: Path) -> None:
    """Warn, which stops the strict build, when the scripts of Material in scripts
    ask for the search index in a way that SEARCH_SCRIPT doesn't redirect.

    The search of every page would find every language again, and nothing else
    would show it; the update of Material that changes it fails instead.
    """
    bundles = [path.read_text(encoding="utf-8") for path in scripts.glob("bundle.*.js")]
    if bundles and not any(
        all(part in bundle for part in SEARCH_REQUEST) for bundle in bundles
    ):
        log.warning(
            "Material no longer asks for %s with an XMLHttpRequest, so the search "
            "of every page would find every language: SEARCH_SCRIPT of "
            ".github/mkdocs_blueprint.py has to follow the way it asks now.",
            website.SEARCH_INDEX,
        )


def write_index(path: Path, data: dict[str, Any]) -> None:
    """Write a search index as the search plugin of Material writes it."""
    text = json.dumps(data, separators=(",", ":"))
    path.write_text(text, encoding="utf-8", newline="\n")


def on_post_template(output_content: str, template_name: str, config: Any) -> str:
    """Keep the 404 page of the default language at the root, with content that
    leads on and the link to the repository of every other page.

    The i18n plugin builds every further language into the same folder, and that
    build would write 404.html at the root again: in the further language, and with
    the language switch of the page that was built last. MkDocs writes no empty page.
    """
    plugin = config.plugins.get("i18n")
    further = plugin is not None and not plugin.is_default_language_build
    if template_name == "404.html":
        if further:
            return ""
        output_content = not_found(output_content, config)
    output_content = website.named_search(output_content)
    return website.source_facts(output_content, BUILT.version)


# The article of the 404 page of Material, which says no more than its heading: a
# project that gives the page content of its own, in an override of the theme,
# keeps it.
MATERIAL_404 = re.compile(
    r'(?P<start><article class="md-content__inner[^"]*"[^>]*>)\s*'
    r"<h1>404 - Not found</h1>\s*(?=</article>)"
)
# The title of a page in its head, which on the 404 page starts with what it is.
PAGE_TITLE = re.compile(r"(?P<start><title>)(?P<rest>.*?</title>)", re.S)
# The words of the 404 page in each language that has them. A website in another
# language takes the English ones, and a further language without them gets no part.
NOT_FOUND = {
    "en": {
        "title": "Page not found",
        "text": (
            "There is no page at this address. It may have moved, or the address "
            "may have a typo."
        ),
        "home": "Go to the home page",
        "search": "The search at the top of every page finds what you looked for.",
    },
    "de": {
        "title": "Seite nicht gefunden",
        "text": (
            "Unter dieser Adresse gibt es keine Seite. Vielleicht ist sie umgezogen, "
            "oder in der Adresse steckt ein Tippfehler."
        ),
        "home": "Zur Startseite",
        "search": "Die Suche oben auf jeder Seite findet, was du gesucht hast.",
    },
    "es": {
        "title": "Página no encontrada",
        "text": (
            "No hay ninguna página en esta dirección. Puede que se haya movido o que "
            "la dirección tenga una errata."
        ),
        "home": "Ir a la página de inicio",
        "search": (
            "La búsqueda en la parte superior de cada página encuentra lo que buscabas."
        ),
    },
    "fr": {
        "title": "Page introuvable",
        "text": (
            "Il n'y a pas de page à cette adresse. Elle a peut-être changé d'adresse, "
            "ou l'adresse contient une faute de frappe."
        ),
        "home": "Aller à la page d'accueil",
        "search": "La recherche en haut de chaque page trouve ce que vous cherchiez.",
    },
    "nl": {
        "title": "Pagina niet gevonden",
        "text": (
            "Op dit adres staat geen pagina. Misschien is die verhuisd, of zit er een "
            "tikfout in het adres."
        ),
        "home": "Naar de startpagina",
        "search": "De zoekfunctie boven aan elke pagina vindt wat je zocht.",
    },
}
# The script of the 404 page, after its content. The pages of the website end in
# .html, so an address in the style of folders, such as faq/ or faq, which most
# websites of MkDocs have and which people guess, leads on to faq.html when that is
# a page; the content shows only when it isn't one either, or without scripts. It
# leads only to pages of its own website: two slashes at the start of an address would
# make what follows them the name of a host.
NOT_FOUND_SCRIPT = (
    "<script>(function(){"
    'var p=location.pathname.replace(/^\\/+/,"/"),'
    't=/[^/]\\/$/.test(p)?p.slice(0,-1)+".html"'
    ':/\\/[^/.]+$/.test(p)?p+".html":"";if(!t)return;'
    'var d=document.getElementById("not-found");d.hidden=true;'
    'fetch(t,{method:"HEAD"}).then(function(r){'
    "if(r.ok)location.replace(t+location.search+location.hash);else d.hidden=false"
    "}).catch(function(){d.hidden=false})"
    "})()</script>"
)


def not_found(output: str, config: Any) -> str:
    """The 404 page of Material with content that leads on: what happened, a link
    to the home page and the hint at the search, in each language of the website
    that has NOT_FOUND, and the script that tries the address as a page of .html.

    GitHub Pages serves the page at the root for a wrong address in any folder, so
    its links start from the path of the address of the website, as MkDocs writes
    those of the theme on it.
    """
    match = MATERIAL_404.search(output)
    if match is None:
        return output
    base = urlsplit(config.site_url or "/").path
    base = base if base.endswith("/") else f"{base}/"
    found = languages(config)
    if found is None:
        spoken = str(config.theme.get("language") or "en")
        homes = [(spoken, base)]
    else:
        spoken = found.default
        homes = [(spoken, base)]
        homes += [(language, f"{base}{language}/") for language in found.further]
    parts: list[str] = []
    for language, home in homes:
        words = NOT_FOUND.get(language)
        if words is None:
            if parts:
                continue
            language, words = "en", NOT_FOUND["en"]
        heading = "h2" if parts else "h1"
        named = f' lang="{language}"' if language != spoken else ""
        parts.append(
            f"<section{named}><{heading}>{words['title']}</{heading}>"
            f"<p>{words['text']}</p>"
            f'<p><a class="md-button md-button--primary" href="{html.escape(home)}">'
            f"{words['home']}</a></p><p>{words['search']}</p></section>"
        )
    content = f'<div id="not-found">{"".join(parts)}</div>{NOT_FOUND_SCRIPT}'
    title = NOT_FOUND.get(spoken, NOT_FOUND["en"])["title"]
    output = output[: match.start()] + match["start"] + content + output[match.end() :]
    return PAGE_TITLE.sub(
        lambda tag: f"{tag['start']}{title} - {tag['rest']}", output, 1
    )


# ---------------------------------------------------------- the page of the automation

# The page of every website that shows how its repository looks after itself, which
# blueprint/website.py writes from the workflows at every build (AUTOMATION there):
# the hooks add it to the files and the menu of the website, serve its pictures and
# fold the section of each workflow.

# The section of a workflow in the HTML of the page: its heading, the only kind that
# the page has at this level, without the link to it that the extension toc puts in
# it, and what follows it, up to the next heading of a workflow or a group, or the end
# of the text, which on a page that a further language shows untranslated is the end
# of the element around it. The section itself holds only paragraphs and a list, and
# what a workflow says in them is escaped.
WORKFLOW_SECTION = re.compile(
    r'(?P<heading><h3\b[^>]*>.*?)(?:<a class="headerlink"[^>]*>.*?</a>)?</h3>'
    r"(?P<body>.*?)(?=<h[23]\b|</div>|\Z)",
    re.S,
)


def automated(config: Any) -> Path | None:
    """The folder of the workflows that the page of the automation shows, or None
    for a website without workflows and for one whose project writes the page."""
    folder = Path(config.config_file_path).parent / ".github/workflows"
    if (Path(config.docs_dir) / website.AUTOMATION).exists() or not any(
        folder.glob("*.y*ml")
    ):
        return None
    return folder


def automation_pages(folder: Path, config: Any) -> dict[str, str]:
    """The page of the automation in the language of the website, and in each
    further one that has its words and no page of the project, by their paths in
    docs/, as blueprint/website.py writes them.

    BUILT.sources becomes the files that they are made of: the workflows and the
    settings, by which redate dates them. BUILT.pictures becomes the pictures of
    their diagrams in PICTURES beside this file, which the website serves in SERVED;
    in the blueprint, which has no such folder, those of docs/images/diagrams/ are
    files of the website already. A missing picture warns, which stops the strict
    build.
    """
    found = languages(config)
    made = website.automation(
        folder,
        Path(config.docs_dir),
        Path(__file__).resolve().parent / website.PICTURES,
        site_name=config.site_name,
        repository=repository_address(config),
        default=found.default if found else str(config.theme.get("language")),
        further=found.further if found else (),
    )
    for names in made.missing:
        log.warning(
            f"The page of the automation lacks the pictures {', '.join(names)}, "
            f"which copier update brings into .github/{website.PICTURES}/."
        )
    BUILT.sources = made.sources
    BUILT.pictures = made.pictures
    return made.pages


def repository_address(config: Any) -> str:
    """The address of the website's repository, such as
    https://github.com/owner/name, or "" when the website does not tell it.

    repo_url is it when its path is owner/name; a website whose repo_url is the
    profile of its owner, such as a personal one, tells it by an absolute edit_uri.
    """
    for value, exact in ((config.repo_url, True), (config.edit_uri, False)):
        address = urlparse(value or "")
        parts = [part for part in address.path.split("/") if part]
        if address.netloc and (len(parts) == 2 or (not exact and len(parts) > 2)):
            return f"{address.scheme}://{address.netloc}/{parts[0]}/{parts[1]}"
    return ""


def folded_workflows(html_text: str) -> str:
    """The HTML of the page of the automation with the section of each workflow in a
    fold, whose title is its heading: a reader sees the list of the workflows and opens
    the one they want, and an anchor still leads to each, since the title of a fold
    always shows and the Material theme opens the fold around the element that a link
    leads to.

    The heading loses the link to it, which the reader finds in the menu of the page
    and in the table at a glance: a control in the title of a fold, itself a control,
    is a violation of WCAG 4.1.2 that the check of the accessibility fails on.
    """
    return WORKFLOW_SECTION.sub(
        r'<details class="blueprint-fold">'
        r"<summary>\g<heading></h3></summary>\g<body></details>",
        html_text,
    )


def on_page_context(context: Any, page: Any, config: Any, nav: Any) -> Any:
    """Fold the section of each workflow on a page of the automation that the hooks
    wrote, which on a phone was three times as tall as any other page of a website;
    a page of the project in its place stays as it is.

    It comes after the search of Material has read the page in this same event: the
    search ends a section at the end of the element around its heading, so that in the
    HTML of a fold it would file the text of each workflow under the heading of its
    group, whose anchor doesn't lead to it.
    """
    if page.file.src_uri in BUILT.pages:
        page.content = folded_workflows(page.content)
    return context


# After the plugin material/search, which has the default priority.
on_page_context.mkdocs_priority = -100  # type: ignore[attr-defined]


def on_nav(nav: Any, config: Any, files: Any) -> Any:
    """Give the pages that the hooks write their text, once the i18n plugin has made
    a file of each language of them in on_files, and before MkDocs reads them, and
    keep the menu of this language for the map of the website.

    They have no file of their own: MkDocs shows no pencil to edit them, and the
    plugin git-revision-date-localized dates them by the build, which redate
    corrects.
    """
    found = languages(config)
    BUILT.menus[found.current if found else ""] = Menu(
        config.site_name, config.site_description, nav
    )
    for file in files:
        text = BUILT.pages.get(file.src_uri)
        if text is not None:
            file.content_string = text
            file.generated_by = __name__
            if file.page is not None:
                file.page.edit_url = None
    return nav


# After the i18n plugin, which translates the menu with -100, and can make a new one.
on_nav.mkdocs_priority = -110  # type: ignore[attr-defined]
