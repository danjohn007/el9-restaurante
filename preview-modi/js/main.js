(function () {
  const header = document.querySelector("[data-header]");
  const navToggle = document.querySelector("[data-nav-toggle]");
  const nav = document.querySelector("[data-nav]");
  const slides = Array.from(document.querySelectorAll(".hero-slide"));
  const dotsWrap = document.querySelector("[data-dots]");
  const prev = document.querySelector("[data-slide-prev]");
  const next = document.querySelector("[data-slide-next]");
  const revealItems = Array.from(document.querySelectorAll(".reveal"));
  let activeSlide = 0;
  let timer = null;

  function setHeaderState() {
    if (!header) return;
    header.classList.toggle("is-scrolled", window.scrollY > 40);
  }

  function closeNav() {
    document.body.classList.remove("nav-open");
    if (navToggle) navToggle.setAttribute("aria-expanded", "false");
  }

  function showSlide(index) {
    if (!slides.length) return;
    activeSlide = (index + slides.length) % slides.length;
    slides.forEach((slide, slideIndex) => {
      slide.classList.toggle("is-active", slideIndex === activeSlide);
    });

    if (dotsWrap) {
      dotsWrap.querySelectorAll("button").forEach((dot, dotIndex) => {
        dot.classList.toggle("is-active", dotIndex === activeSlide);
      });
    }
  }

  function startSlider() {
    if (timer) window.clearInterval(timer);
    timer = window.setInterval(() => showSlide(activeSlide + 1), 5200);
  }

  function buildDots() {
    if (!dotsWrap || !slides.length) return;
    dotsWrap.innerHTML = "";
    slides.forEach((_, index) => {
      const dot = document.createElement("button");
      dot.type = "button";
      dot.setAttribute("aria-label", "Ir al slide " + (index + 1));
      dot.addEventListener("click", () => {
        showSlide(index);
        startSlider();
      });
      dotsWrap.appendChild(dot);
    });
  }

  function initReveal() {
    if (!("IntersectionObserver" in window)) {
      revealItems.forEach((item) => item.classList.add("in-view"));
      return;
    }

    const observer = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add("in-view");
          observer.unobserve(entry.target);
        }
      });
    }, { threshold: 0.16, rootMargin: "0px 0px -40px 0px" });

    revealItems.forEach((item, index) => {
      item.style.transitionDelay = Math.min(index % 4, 3) * 80 + "ms";
      observer.observe(item);
    });
  }

  window.addEventListener("scroll", setHeaderState, { passive: true });
  setHeaderState();

  if (navToggle) {
    navToggle.addEventListener("click", () => {
      const isOpen = document.body.classList.toggle("nav-open");
      navToggle.setAttribute("aria-expanded", String(isOpen));
    });
  }

  if (nav) {
    nav.addEventListener("click", (event) => {
      if (event.target.closest("a")) closeNav();
    });
  }

  buildDots();
  showSlide(0);
  startSlider();

  if (prev) {
    prev.addEventListener("click", () => {
      showSlide(activeSlide - 1);
      startSlider();
    });
  }

  if (next) {
    next.addEventListener("click", () => {
      showSlide(activeSlide + 1);
      startSlider();
    });
  }

  initReveal();
})();
