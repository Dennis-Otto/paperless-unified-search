// The script of every website, which the blueprint keeps current: the hook in
// .github/mkdocs_blueprint.py serves it as assets/javascripts/blueprint.js.
// https://github.com/Dennis-Otto/repo-blueprint

// What scrolls sideways takes the focus, so that a reader scrolls it with the keyboard
// (WCAG 2.1.1): a block of code, and the frame that Material puts around a table, which
// scrolls on a phone. Material does that for a block only once it comes into view, so
// the keyboard would skip those further down, and never for a table. Whether it scrolls
// can change after the load, as a phone turns or a fold opens, and each of them calls
// the observer then; a frame that fits again keeps the focus, which does no harm. The
// frame of a table says which one it is, by the heading above it: a screen reader
// would read out nothing where it stops.
window.addEventListener("load", () => {
  const titleAbove = (element) => {
    let title = "";
    for (const heading of document.querySelectorAll(".md-typeset :is(h1, h2, h3, h4, h5, h6)")) {
      if (!(heading.compareDocumentPosition(element) & Node.DOCUMENT_POSITION_FOLLOWING)) {
        break;
      }
      const words = heading.cloneNode(true);
      words.querySelector(".headerlink")?.remove();
      title = words.textContent.trim();
    }
    return title || document.title;
  };
  const observer = new ResizeObserver((entries) => {
    for (const { target } of entries) {
      if (target.scrollWidth > target.clientWidth && !target.hasAttribute("tabindex")) {
        target.setAttribute("tabindex", "0");
        if (target.matches(".md-typeset__scrollwrap")) {
          target.setAttribute("role", "group");
          target.setAttribute("aria-label", titleAbove(target));
        }
      }
    }
  });
  for (const each of document.querySelectorAll(".md-typeset pre > code, .md-typeset__scrollwrap")) {
    observer.observe(each);
  }
});

// On a window narrower than 76.25em, such as that of a laptop whose reader enlarges the
// page, the menu is a drawer and each of its sections a panel. Material opens and closes
// them with labels, which a pointer reaches and the keyboard doesn't: it skipped the
// button of the drawer and stopped on every link of the closed one, out of sight (WCAG
// 2.1.1 and 2.4.7). So each of these labels takes the focus and says whether its part is
// open; Enter and the space bar open and close it, and the focus follows, into what
// opened and back to what opened it. Escape closes the drawer, and so does a focus that
// leaves it. The stylesheet hides what is closed from the keyboard.
(() => {
  const drawer = document.getElementById("__drawer");
  const opener = document.querySelector('.md-header label[for="__drawer"]');
  const menu = document.querySelector(".md-nav--primary");
  if (!drawer || !opener || !menu) {
    return;
  }
  const narrow = window.matchMedia("(max-width: 76.234375em)");
  // The button of the drawer, those of the sections, and the title of each panel, which
  // leads back.
  const labels = [opener, ...menu.querySelectorAll("label.md-nav__link[for], :scope .md-nav label.md-nav__title[for]")];
  const tabindexes = new Map(labels.map((label) => [label, label.getAttribute("tabindex")]));
  const describe = () => {
    for (const label of labels) {
      if (narrow.matches) {
        label.setAttribute("tabindex", "0");
        label.setAttribute("role", "button");
        label.setAttribute("aria-expanded", String(label.control.checked));
      } else {
        label.removeAttribute("role");
        label.removeAttribute("aria-expanded");
        const tabindex = tabindexes.get(label);
        if (tabindex === null) {
          label.removeAttribute("tabindex");
        } else {
          label.setAttribute("tabindex", tabindex);
        }
      }
    }
  };
  const focusFirst = (part) => {
    const stops = [...part.querySelectorAll('a[href], label[tabindex="0"]')];
    stops.find((stop) => stop.checkVisibility({ visibilityProperty: true }))?.focus();
  };
  const press = (event) => {
    if (event.key !== "Enter" && event.key !== " ") {
      return;
    }
    // Material clicks a label with Enter as well, which would close it again.
    event.preventDefault();
    event.stopPropagation();
    const { currentTarget: label } = event;
    const { control } = label;
    label.click();
    if (!narrow.matches) {
      return;
    }
    if (control === drawer) {
      focusFirst(menu);
    } else {
      const item = control.parentElement;
      focusFirst(control.checked ? item.querySelector(":scope > .md-nav") : item);
    }
  };
  opener.setAttribute("aria-label", menu.getAttribute("aria-label") ?? "");
  for (const label of labels) {
    // The button of a section that has a page of its own is an arrow beside its link.
    if (label !== opener && label.textContent.trim() === "") {
      label.setAttribute("aria-label", label.parentElement.textContent.trim());
    }
    label.addEventListener("keydown", press);
  }
  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && drawer.checked) {
      drawer.click();
      opener.focus();
    }
  });
  menu.addEventListener("focusout", ({ relatedTarget }) => {
    if (drawer.checked && relatedTarget && relatedTarget !== opener && !menu.contains(relatedTarget)) {
      drawer.click();
    }
  });
  document.addEventListener("change", describe);
  narrow.addEventListener("change", describe);
  describe();
})();

// A video that the website shows in place of a GIF plays, muted and in a loop as the
// GIF, while at least half of it is in view, and pauses out of view, so that it loads
// only once a reader scrolls to it. It stays still for a reader whose system asks for
// less motion, and for one who paused it, who start it with its controls.
(() => {
  const still = window.matchMedia("(prefers-reduced-motion: reduce)");
  const videos = document.querySelectorAll("video.blueprint-video");
  if (videos.length === 0 || !("IntersectionObserver" in window)) {
    return;
  }
  const pausedByUs = new WeakSet();
  const pausedByReader = new WeakSet();
  const observer = new IntersectionObserver(
    (entries) => {
      for (const { target: video, isIntersecting } of entries) {
        if (isIntersecting) {
          if (!still.matches && !pausedByReader.has(video)) {
            video.play().catch(() => {});
          }
        } else if (!video.paused) {
          pausedByUs.add(video);
          video.pause();
        }
      }
    },
    { threshold: 0.5 },
  );
  for (const video of videos) {
    video.addEventListener("pause", () => {
      if (!pausedByUs.delete(video)) {
        pausedByReader.add(video);
      }
    });
    video.addEventListener("play", () => pausedByReader.delete(video));
    observer.observe(video);
  }
})();
