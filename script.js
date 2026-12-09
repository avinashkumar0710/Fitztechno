document.addEventListener("DOMContentLoaded", () => {
  // Dynamic Admin/Gym Profile synced from backend profile.php
  let SITE_PROFILE = {
    gym_name: "Fitz Techno Gym",
    owner_name: "Coach Shyam",
    phone: "7389977223",
    phone_display: "+91 73899 77223",
    whatsapp: "917389977223",
    email: "",
    address: "1st Floor, Sangam Complex (Above Sangam Sweets), Shop 201 & 202, Junwani Rd, Near Smriti Nagar Police Station, Bhilai, CG 490020",
    short_address: "1st Floor, Sangam Complex, Smriti Nagar, Bhilai",
    morning_hours: "Opens 6:00 AM",
    evening_hours: "4:00 PM – 10:00 PM",
    plus_code: "6889+73 Bhilai, Chhattisgarh",
    instagram: "https://www.instagram.com/fitztechnogym/",
    youtube: "https://www.youtube.com/@fitztechnogym6702",
  };
  let SITE_PLANS = [];

  const escHtml = (s) =>
    String(s || "").replace(/[&<>"]/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" }[c]));

  const formatPlanPrice = (val) => {
    const raw = String(val || "").trim();
    if (!raw) return "";
    if (/^\d+(?:\.\d+)?$/.test(raw)) {
      return "₹" + Number(raw).toLocaleString("en-IN");
    }
    return raw;
  };

  const applySitePlans = (plans) => {
    if (!Array.isArray(plans) || !plans.length) return;
    SITE_PLANS = plans;

    const rateSummaryHtml = plans
      .map((p) => {
        const price = formatPlanPrice(p.price);
        const sub = p.subtitle ? ` <small>${escHtml(p.subtitle)}</small>` : "";
        return `<strong>${escHtml(p.title)}</strong> (${escHtml(price)}${sub})`;
      })
      .join(", ");

    const plansGrid = document.getElementById("plansGrid");
    if (plansGrid) {
      plansGrid.innerHTML = plans
        .map((p) => {
          const featured = p.best ? " featured" : "";
          const btnCls = p.best ? "btn btn-primary btn-full" : "btn btn-outline btn-full";
          const msg = `Hi ${SITE_PROFILE.gym_name}! I'm interested in the ${p.title} membership plan. Please share current rates.`;
          const wa = `https://wa.me/${SITE_PROFILE.whatsapp}?text=${encodeURIComponent(msg)}`;
          const feats = (p.features || [])
            .map((f) => `<li>${escHtml(f)}</li>`)
            .join("");
          return `
            <article class="plan-card${featured}">
              <div>
                ${p.badge ? `<span class="plan-tag">${escHtml(p.badge)}</span>` : ""}
                <h3>${escHtml(p.title)}</h3>
                <div class="plan-price">${escHtml(formatPlanPrice(p.price))} ${p.subtitle ? `<small>${escHtml(p.subtitle)}</small>` : ""}</div>
                <ul class="plan-features">${feats}</ul>
              </div>
              <a href="${wa}" target="_blank" rel="noopener" class="${btnCls}">Enquire on WhatsApp</a>
            </article>`;
        })
        .join("");
    }

    document.querySelectorAll(".pricing-note").forEach((noteBox) => {
      const h = (noteBox.querySelector("h3")?.textContent || "").toLowerCase();
      if (!h.includes("membership plans")) return;
      const pEl = noteBox.querySelector("p");
      if (pEl) {
        pEl.innerHTML = `Available plans: ${rateSummaryHtml} (1-on-1 personal training charged separately). Call <a href="tel:+91${escHtml(SITE_PROFILE.phone)}" style="color:var(--accent);font-weight:600;">${escHtml(SITE_PROFILE.phone_display)}</a> or visit us at Plus Code <code>${escHtml(SITE_PROFILE.plus_code)}</code>.`;
      }
    });

    document.querySelectorAll(".faq-item").forEach((item) => {
      const q = (item.querySelector(".faq-q")?.textContent || "").toLowerCase();
      const ans = item.querySelector(".faq-a");
      if (ans && /fee|membership/.test(q)) {
        ans.innerHTML = `Current plans &amp; rates: ${rateSummaryHtml}. 1-on-1 personal training is charged separately.`;
      }
    });
  };

  const applySiteProfile = (p) => {
    if (!p || !p.phone) return;
    SITE_PROFILE = { ...SITE_PROFILE, ...p };
    document.querySelectorAll('a[href^="tel:"]').forEach((a) => {
      a.href = `tel:+91${SITE_PROFILE.phone}`;
      a.childNodes.forEach((n) => {
        if (n.nodeType === 3 && /\+?91[\s-]?\d{5}[\s-]?\d{5}|\d{10}/.test(n.textContent)) {
          n.textContent = n.textContent.replace(/\+?91[\s-]?\d{5}[\s-]?\d{5}|\d{10}/g, SITE_PROFILE.phone_display);
        }
      });
    });
    document.querySelectorAll('a[href*="wa.me/"]').forEach((a) => {
      a.href = a.href.replace(/wa\.me\/\d+/i, `wa.me/${SITE_PROFILE.whatsapp}`);
    });
    document.querySelectorAll(".marquee-track span, .pricing-note p").forEach((el) => {
      if (el.querySelector("a")) return;
      if (/Call\s+\+?91[\s-]?\d{5}[\s-]?\d{5}/i.test(el.textContent)) {
        el.textContent = el.textContent.replace(/\+?91[\s-]?\d{5}[\s-]?\d{5}/g, SITE_PROFILE.phone_display);
      }
    });
    document.querySelectorAll(".plus-code code, .map-actions code").forEach((el) => {
      if (SITE_PROFILE.plus_code) el.textContent = SITE_PROFILE.plus_code;
    });
    document.querySelectorAll(".brand-text strong").forEach((el) => {
      el.textContent = SITE_PROFILE.gym_name.toUpperCase();
    });
    document.querySelectorAll(".footer-bottom > span:first-child").forEach((el) => {
      const yr = el.querySelector("#year");
      const yrVal = yr ? yr.textContent : String(new Date().getFullYear());
      el.innerHTML = `&copy; <span id="year">${escHtml(yrVal)}</span> ${escHtml(SITE_PROFILE.gym_name)}, Bhilai.`;
    });
    document.querySelectorAll(".footer-addr, .map-actions span:first-child").forEach((el) => {
      if (SITE_PROFILE.address) el.textContent = SITE_PROFILE.address;
    });
    if (document.querySelector(".timings-layout") && SITE_PROFILE.address) {
      const heroP = document.querySelector(".page-hero p");
      if (heroP) heroP.textContent = SITE_PROFILE.address;
    }
    document.querySelectorAll(".shift-card").forEach((card) => {
      const tag = (card.querySelector(".shift-tag")?.textContent || "").toLowerCase();
      const st = card.querySelector("strong");
      if (!st) return;
      if (tag.includes("morning") && SITE_PROFILE.morning_hours) st.textContent = SITE_PROFILE.morning_hours;
      if (tag.includes("evening") && SITE_PROFILE.evening_hours) st.textContent = SITE_PROFILE.evening_hours;
    });
    document.querySelectorAll(".faq-item").forEach((item) => {
      const q = (item.querySelector(".faq-q")?.textContent || "").toLowerCase();
      const ans = item.querySelector(".faq-a");
      if (!ans) return;
      if (/timing/.test(q)) {
        ans.innerHTML = `Morning session: <strong>${escHtml(SITE_PROFILE.morning_hours)}</strong>. Evening session: <strong>${escHtml(SITE_PROFILE.evening_hours)}</strong> (Mon&ndash;Sat). Call <a href="tel:+91${escHtml(SITE_PROFILE.phone)}" style="color:var(--accent);font-weight:600;">${escHtml(SITE_PROFILE.phone_display)}</a> to confirm Sunday or holiday hours.`;
      } else if (/located|address/.test(q)) {
        ans.innerHTML = `${escHtml(SITE_PROFILE.address)} (Google Plus Code: <code>${escHtml(SITE_PROFILE.plus_code)}</code>).`;
      } else if (/unisex/.test(q)) {
        ans.innerHTML = `Yes, ${escHtml(SITE_PROFILE.gym_name)} is a fully air-conditioned (AC) unisex fitness facility welcoming both men and women.`;
      }
    });
    const footerConnect = document.querySelector(".footer-grid > div:last-child .footer-links");
    if (footerConnect) {
      let emailLi = footerConnect.querySelector(".footer-email-item");
      const em = (SITE_PROFILE.email || "").trim();
      if (em) {
        if (!emailLi) {
          emailLi = document.createElement("li");
          emailLi.className = "footer-email-item";
          footerConnect.appendChild(emailLi);
        }
        emailLi.innerHTML = `<a href="mailto:${escHtml(em)}"><svg class="footer-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2zm8 7l8-5H4l8 5zm0 2l-8-5v10h16V8l-8 5z"/></svg>${escHtml(em)}</a>`;
      } else if (emailLi) {
        emailLi.remove();
      }
    }
    if (SITE_PROFILE.instagram) {
      document.querySelectorAll('a[href*="instagram.com"]').forEach((a) => (a.href = SITE_PROFILE.instagram));
    }
    if (SITE_PROFILE.youtube) {
      document.querySelectorAll('a[href*="youtube.com"]').forEach((a) => (a.href = SITE_PROFILE.youtube));
    }
    const dietSub = document.querySelector("#dietModal p");
    if (dietSub && SITE_PROFILE.owner_name) {
      dietSub.textContent = `Drop your name & WhatsApp number — ${SITE_PROFILE.owner_name} will send a starter fat-loss or muscle-gain plan.`;
    }
    if (SITE_PLANS.length) {
      applySitePlans(SITE_PLANS);
    }
  };

  try {
    const cachedProf = JSON.parse(localStorage.getItem("fitz_site_profile_cache") || "null");
    if (cachedProf) applySiteProfile(cachedProf);
    const cachedPlans = JSON.parse(localStorage.getItem("fitz_site_plans_cache") || "null");
    if (Array.isArray(cachedPlans) && cachedPlans.length) applySitePlans(cachedPlans);
  } catch (e) {}

  fetch("profile.php", { cache: "no-store" })
    .then((r) => (r.ok ? r.json() : null))
    .then((p) => {
      if (p) {
        try { localStorage.setItem("fitz_site_profile_cache", JSON.stringify(p)); } catch (e) {}
        applySiteProfile(p);
      }
    })
    .catch(() => {});

  fetch("plans.php", { cache: "no-store" })
    .then((r) => (r.ok ? r.json() : null))
    .then((data) => {
      if (data && Array.isArray(data.plans) && data.plans.length) {
        try { localStorage.setItem("fitz_site_plans_cache", JSON.stringify(data.plans)); } catch (e) {}
        applySitePlans(data.plans);
      }
    })
    .catch(() => {});

  const reviewsGrid = document.getElementById("reviewsGrid");
  if (reviewsGrid) {
    fetch("reviews.php", { cache: "no-store" })
      .then((r) => (r.ok ? r.json() : null))
      .then((data) => {
        if (!data || !Array.isArray(data.reviews) || !data.reviews.length) return;
        const heroEye = document.getElementById("reviewsHeroEyebrow");
        if (heroEye) {
          heroEye.innerHTML = `${escHtml(data.rating)} &#9733; Rating &bull; ${escHtml(data.total_reviews)}+ Google Reviews &bull; ${escHtml(data.justdial_ratings || 263)}+ Justdial Ratings`;
        }
        const metaEl = document.getElementById("reviewsSyncMeta");
        if (metaEl) {
          let nextFmt = data.next_auto_update || "";
          if (/^\d{4}-\d{2}-\d{2}$/.test(nextFmt)) {
            const [y, m, d] = nextFmt.split("-").map(Number);
            nextFmt = new Date(y, m - 1, d).toLocaleDateString("en-IN", { day: "2-digit", month: "short", year: "numeric" });
          }
          metaEl.textContent = `Last updated: ${data.last_updated || ""} IST · Auto-updates on last day of every month (${nextFmt})`;
        }
        reviewsGrid.innerHTML = data.reviews
          .map((rv) => {
            const stars = "&#9733;".repeat(Math.max(1, Math.min(5, Number(rv.rating) || 5)));
            return `
              <blockquote class="review-card">
                <div style="color:#f59e0b;font-size:.92rem;letter-spacing:1px;margin-bottom:8px" aria-label="${Number(rv.rating) || 5} out of 5 stars">${stars}</div>
                <p>&ldquo;${escHtml(rv.text)}&rdquo;</p>
                <footer style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap">
                  <span>&mdash; ${escHtml(rv.author)}${rv.time_desc ? ` <small style="opacity:.75">(${escHtml(rv.time_desc)})</small>` : ""}</span>
                  <small style="padding:2px 8px;border-radius:999px;background:rgba(255,90,31,.12);color:var(--accent);font-weight:600;font-size:.72rem">${escHtml(rv.source || "Google")}</small>
                </footer>
              </blockquote>`;
          })
          .join("");
      })
      .catch(() => {});
  }

  const bindTenDigitPhone = (inputEl, errEl) => {
    if (!inputEl) return { validate: () => true };
    const cleanDigits = () => {
      let d = inputEl.value.replace(/\D/g, "");
      if (d.length === 12 && d.startsWith("91")) d = d.slice(2);
      inputEl.value = d.slice(0, 10);
      if (errEl && /^\d{10}$/.test(inputEl.value)) errEl.style.display = "none";
    };
    inputEl.addEventListener("input", cleanDigits);
    return {
      validate: () => {
        cleanDigits();
        if (/^\d{10}$/.test(inputEl.value)) {
          if (errEl) errEl.style.display = "none";
          return true;
        }
        if (errEl) {
          errEl.textContent = "Please enter a valid 10-digit mobile number (numbers only).";
          errEl.style.display = "block";
        }
        inputEl.focus();
        return false;
      },
    };
  };

  const attachLiveDraft = (formEl, storageKey, getPayload) => {
    let draftId = sessionStorage.getItem(storageKey);
    if (!draftId) {
      draftId = "drf_" + Math.random().toString(36).slice(2, 12);
      sessionStorage.setItem(storageKey, draftId);
    }
    let timer = null;
    let lastSent = "";
    const pushDraft = (useBeacon = false) => {
      const p = getPayload();
      if (!p.name && !p.phone) return;
      const bodyObj = { ...p, draft_id: draftId, status: "Draft (Typing)" };
      const json = JSON.stringify(bodyObj);
      if (json === lastSent) return;
      lastSent = json;
      if (useBeacon && navigator.sendBeacon) {
        navigator.sendBeacon("lead.php", new Blob([json], { type: "application/json" }));
        return;
      }
      fetch("lead.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        keepalive: true,
        body: json,
      }).catch(() => {});
    };
    const schedule = () => {
      clearTimeout(timer);
      timer = setTimeout(() => pushDraft(false), 600);
    };
    formEl.addEventListener("input", schedule);
    formEl.addEventListener("change", schedule);
    window.addEventListener("pagehide", () => pushDraft(true));
    return {
      submitFinal: (p) => {
        clearTimeout(timer);
        const bodyObj = { ...p, draft_id: draftId, status: "New" };
        lastSent = JSON.stringify(bodyObj);
        fetch("lead.php", {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          keepalive: true,
          body: lastSent,
        }).catch(() => {});
        sessionStorage.removeItem(storageKey);
      },
    };
  };

  // Footer year
  const yearEl = document.getElementById("year");
  if (yearEl) yearEl.textContent = new Date().getFullYear();

  // Mobile Menu Toggle + Mobile-only Nav Icons
  const menuToggle = document.getElementById("menuToggle");
  const navLinks = document.getElementById("navLinks");
  if (navLinks) {
    const NAV_ICONS = {
      "index.html": '<path d="M10 20v-6h4v6h5v-8h3L12 3 2 12h3v8z"/>',
      "about.html": '<path d="M12 2a10 10 0 1 0 10 10A10 10 0 0 0 12 2zm1 15h-2v-6h2zm0-8h-2V7h2z"/>',
      "programs.html": '<path d="M20.57 14.86L22 13.43 20.57 12 17 15.57 8.43 7 12 3.43 10.57 2 9.14 3.43 7.71 2 5.57 4.14 4.14 2.71 2.71 4.14l1.43 1.43L2 7.71l1.43 1.43L2 10.57 3.43 12 7 8.43 15.57 17 12 20.57 13.43 22l1.43-1.43L16.29 22l2.14-2.14 1.43 1.43 1.43-1.43-1.43-1.43L22 16.29z"/>',
      "plans.html": '<path d="M20 6H4c-1.1 0-2 .9-2 2v8c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V8c0-1.1-.9-2-2-2zm0 10H4V8h16v8zM6 10h6v2H6zm0 3h4v2H6z"/>',
      "equipment.html": '<path d="M19 5h-2V3H7v2H5c-1.1 0-2 .9-2 2v1c0 2.55 1.92 4.63 4.39 4.94A5.01 5.01 0 0 0 11 15.9V19H7v2h10v-2h-4v-3.1a5.01 5.01 0 0 0 3.61-2.96C19.08 12.63 21 10.55 21 8V7c0-1.1-.9-2-2-2zM5 8V7h2v3.82C5.84 10.4 5 9.3 5 8zm14 0c0 1.3-.84 2.4-2 2.82V7h2v1z"/>',
      "gallery.html": '<path d="M21 19V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2zM8.5 13.5l2.5 3.01L14.5 12l4.5 6H5l3.5-4.5z"/>',
      "videos.html": '<path d="M17 10.5V7c0-.55-.45-1-1-1H4c-.55 0-1 .45-1 1v10c0 .55.45 1 1 1h12c.55 0 1-.45 1-1v-3.5l4 4v-11l-4 4z"/>',
      "bmi.html": '<path d="M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-7 3c1.93 0 3.5 1.57 3.5 3.5S13.93 13 12 13s-3.5-1.57-3.5-3.5S10.07 6 12 6zm7 13H5v-.23c0-.62.28-1.2.76-1.58C7.47 15.82 9.64 15 12 15s4.53.82 6.24 2.19c.48.38.76.97.76 1.58V19z"/>',
      "reviews.html": '<path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>',
      "faq.html": '<path d="M11 18h2v-2h-2v2zm1-16C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 18c-4.41 0-8-3.59-8-8s3.59-8 8-8 8 3.59 8 8-3.59 8-8 8zm0-14c-2.21 0-4 1.79-4 4h2c0-1.1.9-2 2-2s2 .9 2 2c0 2-3 1.75-3 5h2c0-2.25 3-2.5 3-5 0-2.21-1.79-4-4-4z"/>',
      "contact.html": '<path d="M6.62 10.79a15.05 15.05 0 0 0 6.59 6.59l2.2-2.2a1 1 0 0 1 1.01-.24c1.12.37 2.33.57 3.58.57a1 1 0 0 1 1 1V20a1 1 0 0 1-1 1C10.61 21 3 13.39 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.25.2 2.46.57 3.58a1 1 0 0 1-.25 1.01l-2.2 2.2z"/>',
    };
    navLinks.querySelectorAll("a").forEach((a) => {
      const href = a.getAttribute("href");
      if (NAV_ICONS[href] && !a.querySelector(".nav-mob-icon")) {
        const ic = document.createElement("span");
        ic.className = "nav-mob-icon";
        ic.setAttribute("aria-hidden", "true");
        ic.innerHTML = `<svg viewBox="0 0 24 24">${NAV_ICONS[href]}</svg>`;
        a.prepend(ic);
      }
    });
  }
  if (menuToggle && navLinks) {
    menuToggle.addEventListener("click", () => {
      const open = navLinks.classList.toggle("open");
      menuToggle.setAttribute("aria-expanded", String(open));
    });
    navLinks.querySelectorAll("a").forEach((link) => {
      link.addEventListener("click", () => {
        navLinks.classList.remove("open");
        menuToggle.setAttribute("aria-expanded", "false");
      });
    });
  }

  // Photo Gallery with Category Filtering, Pagination & Lightbox
  const rawImages = Array.isArray(window.FITZ_IMAGES) ? window.FITZ_IMAGES : [];
  const images = rawImages.map((item) =>
    typeof item === "string" ? { src: item, category: "workout" } : item
  );
  const galleryGrid = document.getElementById("galleryGrid");
  const galleryCount = document.getElementById("galleryCount");
  const loadMoreImagesBtn = document.getElementById("loadMoreImages");
  const galleryFilterBtns = document.querySelectorAll("#galleryFilters .filter-btn");
  let activeGalleryFilter = "all";
  let visibleImages = 0;
  const maxLimit = galleryGrid && galleryGrid.dataset.limit ? parseInt(galleryGrid.dataset.limit, 10) : images.length;
  const IMG_BATCH = Math.min(16, maxLimit);

  function getFilteredImages() {
    if (activeGalleryFilter === "all") return images;
    return images.filter((img) => img.category === activeGalleryFilter);
  }

  function renderMoreImages(reset = false) {
    if (!galleryGrid) return;
    const list = getFilteredImages();
    if (reset) {
      galleryGrid.innerHTML = "";
      visibleImages = 0;
    }
    if (galleryCount) galleryCount.textContent = `(${list.length} Photos)`;

    const cap = Math.min(maxLimit, list.length);
    const nextEnd = Math.min(visibleImages + IMG_BATCH, cap);
    const frag = document.createDocumentFragment();

    for (let i = visibleImages; i < nextEnd; i++) {
      const item = list[i];
      const btn = document.createElement("button");
      btn.className = "gallery-item";
      btn.type = "button";
      btn.setAttribute("aria-label", `View gym photo ${i + 1}`);
      const img = document.createElement("img");
      img.src = item.src;
      img.alt = `Fitz Techno Gym Photo ${i + 1}`;
      img.loading = "lazy";
      btn.appendChild(img);
      btn.addEventListener("click", () => openLightbox(i));
      frag.appendChild(btn);
    }

    galleryGrid.appendChild(frag);
    visibleImages = nextEnd;

    if (loadMoreImagesBtn) {
      if (visibleImages >= list.length) {
        loadMoreImagesBtn.style.display = "none";
      } else {
        loadMoreImagesBtn.style.display = "inline-flex";
        loadMoreImagesBtn.textContent = `+ Load More Photos (${list.length - visibleImages} left)`;
      }
    }
  }

  galleryFilterBtns.forEach((btn) => {
    btn.addEventListener("click", () => {
      galleryFilterBtns.forEach((b) => b.classList.remove("active"));
      btn.classList.add("active");
      activeGalleryFilter = btn.dataset.filter || "all";
      renderMoreImages(true);
    });
  });

  if (loadMoreImagesBtn) {
    loadMoreImagesBtn.addEventListener("click", () => renderMoreImages(false));
  }
  renderMoreImages(true);

  // Lightbox Modal
  const lightboxModal = document.getElementById("lightboxModal");
  const lightboxImg = document.getElementById("lightboxImg");
  const lightboxCaption = document.getElementById("lightboxCaption");
  const lightboxClose = document.getElementById("lightboxClose");
  const lightboxPrev = document.getElementById("lightboxPrev");
  const lightboxNext = document.getElementById("lightboxNext");
  let currentImgIndex = 0;

  function openLightbox(index) {
    const list = getFilteredImages();
    if (!list.length) return;
    currentImgIndex = (index + list.length) % list.length;
    lightboxImg.src = list[currentImgIndex].src;
    lightboxCaption.textContent = `Photo ${currentImgIndex + 1} of ${list.length}`;
    lightboxModal.classList.add("open");
    lightboxModal.setAttribute("aria-hidden", "false");
  }

  function closeLightbox() {
    lightboxModal.classList.remove("open");
    lightboxModal.setAttribute("aria-hidden", "true");
    lightboxImg.src = "";
  }

  if (lightboxClose) lightboxClose.addEventListener("click", closeLightbox);
  if (lightboxPrev) lightboxPrev.addEventListener("click", () => openLightbox(currentImgIndex - 1));
  if (lightboxNext) lightboxNext.addEventListener("click", () => openLightbox(currentImgIndex + 1));
  if (lightboxModal) {
    lightboxModal.addEventListener("click", (e) => {
      if (e.target === lightboxModal) closeLightbox();
    });
  }

  // Video Showcase with Category Filtering & Modal
  const videos = Array.isArray(window.FITZ_VIDEOS) ? window.FITZ_VIDEOS : [];
  const videoGrid = document.getElementById("videoGrid");
  const videoCount = document.getElementById("videoCount");
  const loadMoreVideosBtn = document.getElementById("loadMoreVideos");
  const filterButtons = document.querySelectorAll("#videoFilters .filter-btn");
  let activeFilter = "all";
  let visibleVideos = 0;
  const VID_BATCH = 6;

  if (videoCount) videoCount.textContent = `(${videos.length} Videos)`;

  function getFilteredVideos() {
    if (activeFilter === "all") return videos;
    return videos.filter((v) => v.category === activeFilter);
  }

  function renderVideos(reset = false) {
    if (!videoGrid) return;
    const list = getFilteredVideos();
    if (reset) {
      videoGrid.innerHTML = "";
      visibleVideos = 0;
    }
    const nextEnd = Math.min(visibleVideos + VID_BATCH, list.length);
    const frag = document.createDocumentFragment();

    for (let i = visibleVideos; i < nextEnd; i++) {
      const item = list[i];
      const safeSrc = item.file.replace(/#/g, "%23");
      const card = document.createElement("button");
      card.className = "video-card";
      card.type = "button";
      card.innerHTML = `
        <div class="video-thumb">
          <video src="${safeSrc}#t=0.5" preload="metadata" muted playsinline></video>
          <div class="play-badge"><span>&#9654;</span></div>
        </div>
        <div class="video-meta">
          <span class="video-cat">${item.category}</span>
          <h3></h3>
        </div>
      `;
      card.querySelector("h3").textContent = item.title;
      card.addEventListener("click", () => openVideoModal(item));
      frag.appendChild(card);
    }

    videoGrid.appendChild(frag);
    visibleVideos = nextEnd;

    if (loadMoreVideosBtn) {
      if (visibleVideos >= list.length) {
        loadMoreVideosBtn.style.display = "none";
      } else {
        loadMoreVideosBtn.style.display = "inline-flex";
        loadMoreVideosBtn.textContent = `Load More Videos (${list.length - visibleVideos} remaining)`;
      }
    }
  }

  filterButtons.forEach((btn) => {
    btn.addEventListener("click", () => {
      filterButtons.forEach((b) => b.classList.remove("active"));
      btn.classList.add("active");
      activeFilter = btn.dataset.filter || "all";
      renderVideos(true);
    });
  });

  if (loadMoreVideosBtn) {
    loadMoreVideosBtn.addEventListener("click", () => renderVideos(false));
  }
  renderVideos(true);

  // Video Modal
  const videoModal = document.getElementById("videoModal");
  const modalVideoPlayer = document.getElementById("modalVideoPlayer");
  const videoModalTitle = document.getElementById("videoModalTitle");
  const videoModalClose = document.getElementById("videoModalClose");

  function openVideoModal(item) {
    modalVideoPlayer.src = item.file.replace(/#/g, "%23");
    videoModalTitle.textContent = item.title;
    videoModal.classList.add("open");
    videoModal.setAttribute("aria-hidden", "false");
    modalVideoPlayer.play().catch(() => {});
  }

  function closeVideoModal() {
    modalVideoPlayer.pause();
    modalVideoPlayer.removeAttribute("src");
    modalVideoPlayer.load();
    videoModal.classList.remove("open");
    videoModal.setAttribute("aria-hidden", "true");
  }

  if (videoModalClose) videoModalClose.addEventListener("click", closeVideoModal);
  if (videoModal) {
    videoModal.addEventListener("click", (e) => {
      if (e.target === videoModal) closeVideoModal();
    });
  }

  // Keyboard navigation for modals
  document.addEventListener("keydown", (e) => {
    if (lightboxModal && lightboxModal.classList.contains("open")) {
      if (e.key === "Escape") closeLightbox();
      if (e.key === "ArrowLeft") openLightbox(currentImgIndex - 1);
      if (e.key === "ArrowRight") openLightbox(currentImgIndex + 1);
    } else if (videoModal && videoModal.classList.contains("open")) {
      if (e.key === "Escape") closeVideoModal();
    }
  });

  // Trial / WhatsApp Enquiry Form
  const trialForm = document.getElementById("trialForm");
  if (trialForm) {
    const leadNameEl = document.getElementById("leadName");
    const leadPhoneEl = document.getElementById("leadPhone");
    const leadGoalEl = document.getElementById("leadGoal");
    const leadShiftEl = document.getElementById("leadShift");
    const phoneCtrl = bindTenDigitPhone(leadPhoneEl, document.getElementById("leadPhoneErr"));
    const getTrialPayload = () => ({
      type: "Trial / Enquiry",
      name: (leadNameEl?.value || "").trim(),
      phone: (leadPhoneEl?.value || "").trim(),
      goal: leadGoalEl?.value || "",
      shift: leadShiftEl?.value || "",
      branch: SITE_PROFILE.short_address || "Smriti Nagar, Bhilai",
      page: location.pathname.split("/").pop() || "contact.html",
    });
    const draftCtrl = attachLiveDraft(trialForm, "fitz_trial_draft_id", getTrialPayload);

    trialForm.addEventListener("submit", (e) => {
      e.preventDefault();
      if (!phoneCtrl.validate()) return;
      const p = getTrialPayload();
      draftCtrl.submitFinal(p);

      const msg = `Hi ${SITE_PROFILE.gym_name}! My name is ${p.name} (${p.phone}). I'd like to book a free trial / enquire about membership.\nGoal: ${p.goal}\nPreferred Shift: ${p.shift}`;
      const waUrl = `https://wa.me/${SITE_PROFILE.whatsapp}?text=${encodeURIComponent(msg)}`;
      window.open(waUrl, "_blank", "noopener");
    });
  }

  // BMI Calculator & Daily Calorie/Protein Targets
  const bmiForm = document.getElementById("bmiForm");
  if (bmiForm) {
    const calcBMI = () => {
      const gender = document.getElementById("bmiGender").value;
      const age = parseFloat(document.getElementById("bmiAge").value) || 25;
      const weight = parseFloat(document.getElementById("bmiWeight").value) || 70;
      const heightCm = parseFloat(document.getElementById("bmiHeight").value) || 170;
      const activity = parseFloat(document.getElementById("bmiActivity").value) || 1.55;
      const goal = document.getElementById("bmiGoal").value;

      const heightM = heightCm / 100;
      const bmi = weight / (heightM * heightM);

      let cat = "Normal Weight";
      let catClass = "";
      if (bmi < 18.5) {
        cat = "Underweight";
        catClass = "under";
      } else if (bmi < 25) {
        cat = "Normal Weight";
        catClass = "";
      } else if (bmi < 30) {
        cat = "Overweight";
        catClass = "over";
      } else {
        cat = "Obese";
        catClass = "obese";
      }

      // Mifflin-St Jeor BMR
      const bmr = Math.round(
        10 * weight + 6.25 * heightCm - 5 * age + (gender === "male" ? 5 : -161)
      );
      const tdee = Math.round(bmr * activity);

      let calTarget = tdee;
      let calNote = "Maintenance calories to hold your current weight.";
      let protPerKg = 1.6;
      let protRange = [1.4, 1.8];

      if (goal === "cut") {
        calTarget = Math.max(1200, tdee - 500);
        calNote = "Includes a 500 kcal daily deficit for steady fat loss.";
        protPerKg = 2.0;
        protRange = [1.8, 2.2];
      } else if (goal === "bulk") {
        calTarget = tdee + 300;
        calNote = "Includes a +300 kcal surplus for lean muscle gain.";
        protPerKg = 1.9;
        protRange = [1.6, 2.2];
      }

      const proteinG = Math.round(weight * protPerKg);
      const protMin = Math.round(weight * protRange[0]);
      const protMax = Math.round(weight * protRange[1]);

      // Fats ~25% of calories, remaining calories to carbs
      const fatG = Math.round((calTarget * 0.25) / 9);
      const carbG = Math.max(0, Math.round((calTarget - proteinG * 4 - fatG * 9) / 4));

      document.getElementById("bmiValue").textContent = bmi.toFixed(1);
      const badgeEl = document.getElementById("bmiCategory");
      badgeEl.textContent = cat;
      badgeEl.className = `bmi-badge ${catClass}`.trim();

      document.getElementById("bmrValue").textContent = bmr.toLocaleString();
      document.getElementById("tdeeValue").textContent = tdee.toLocaleString();
      document.getElementById("calorieTarget").textContent = `${calTarget.toLocaleString()} kcal`;
      document.getElementById("calorieNote").textContent = calNote;
      document.getElementById("proteinTarget").textContent = `${proteinG} g / day`;
      document.getElementById("proteinRange").textContent =
        `Recommended range: ${protMin}g – ${protMax}g (${protRange[0]}–${protRange[1]} g/kg)`;

      document.getElementById("macroProtein").textContent = `${proteinG}g`;
      document.getElementById("macroCarbs").textContent = `${carbG}g`;
      document.getElementById("macroFats").textContent = `${fatG}g`;

      // Position marker along 0-40 BMI scale
      const pct = Math.min(98, Math.max(2, (bmi / 40) * 100));
      document.getElementById("bmiMarker").style.left = `${pct}%`;

      // Update WhatsApp share link with calculated targets
      const waBtn = document.getElementById("bmiWhatsAppBtn");
      if (waBtn) {
        const goalLabel = document.getElementById("bmiGoal").selectedOptions[0].textContent;
        const msg = `Hi ${SITE_PROFILE.gym_name}! Here are my calculated fitness stats:\nBMI: ${bmi.toFixed(1)} (${cat})\nGoal: ${goalLabel}\nDaily Target: ${calTarget} kcal | ${proteinG}g Protein\nI'd like a customized workout & nutrition plan.`;
        waBtn.href = `https://wa.me/${SITE_PROFILE.whatsapp}?text=${encodeURIComponent(msg)}`;
      }

      if (typeof renderDietPreview === "function") {
        renderDietPreview(goal);
      }
    };

    // Free Diet Preview (Vegetarian / Non-Vegetarian)
    const dietMealGrid = document.getElementById("dietMealGrid");
    const dietGoalLabel = document.getElementById("dietGoalLabel");
    const dietTabs = document.querySelectorAll("#dietTypeTabs .filter-btn");
    let activeDiet = "veg";

    const DIET_PLANS = {
      veg: {
        cut: [
          { time: "Breakfast", title: "Oats & Paneer Bhurji", desc: "50g rolled oats in water/skimmed milk + 100g low-fat paneer bhurji & green tea." },
          { time: "Lunch", title: "Dal, Roti & Salad", desc: "2 multigrain rotis, 1 bowl thick moong/masoor dal, 100g curd & cucumber-tomato salad." },
          { time: "Post-Workout", title: "Soy Chunks / Whey", desc: "50g boiled soy chunks stir-fry (or 1 scoop whey) + 1 apple or black coffee pre-workout." },
          { time: "Dinner", title: "Grilled Paneer & Veggies", desc: "150g grilled paneer/tofu with sauteed broccoli, bell peppers & clear vegetable soup." },
        ],
        maintain: [
          { time: "Breakfast", title: "Besan Chilla & Curd", desc: "2–3 besan-paneer chillas with mint chutney + 1 bowl low-fat curd & soaked almonds." },
          { time: "Lunch", title: "Balanced Thali", desc: "2 rotis, 1 cup steamed rice, 1 bowl rajma/dal, seasonal sabzi & fresh green salad." },
          { time: "Post-Workout", title: "Sprouts & Whey / Milk", desc: "1 bowl moong sprouts chaat + 1 scoop whey or 250ml toned milk with 1 banana." },
          { time: "Dinner", title: "Paneer / Soya & Roti", desc: "150g paneer or 60g soy chunks curry with 2 rotis & steamed veggies." },
        ],
        bulk: [
          { time: "Breakfast", title: "High-Calorie Oats Shake", desc: "80g oats, 300ml milk, 1 banana, 2 tbsp peanut butter & 1 scoop whey/paneer." },
          { time: "Lunch", title: "Rajma / Paneer Rice Bowl", desc: "1.5 cups rice, 1 bowl rajma or dal, 150g paneer bhurji & 1 bowl curd." },
          { time: "Post-Workout", title: "Soy Chunks & Sweet Potato", desc: "60g soy chunks + 150g boiled sweet potato + handful of roasted peanuts." },
          { time: "Dinner", title: "Paneer Tikka & Multigrain Roti", desc: "200g paneer tikka/curry with 3 rotis, dal & mixed veggies before bed." },
        ],
      },
      nonveg: {
        cut: [
          { time: "Breakfast", title: "Egg White Omelette & Toast", desc: "4 egg whites + 1 whole egg veggie omelette with 1–2 brown bread slices & black coffee." },
          { time: "Lunch", title: "Grilled Chicken & Salad", desc: "150g grilled chicken breast, 1 multigrain roti or 100g rice, green salad & dal." },
          { time: "Post-Workout", title: "Whey / Boiled Eggs", desc: "1 scoop whey protein (or 4 boiled egg whites) + 1 medium guava or apple." },
          { time: "Dinner", title: "Fish / Chicken & Veggies", desc: "150g baked/pan-seared fish or chicken with sauteed greens & clear soup." },
        ],
        maintain: [
          { time: "Breakfast", title: "Whole Eggs & Oats", desc: "3 whole eggs (boiled/scrambled) + 50g oats with berries or 1 banana." },
          { time: "Lunch", title: "Chicken Curry & Rice/Roti", desc: "150g home-style chicken, 2 rotis, 1 small bowl rice, dal & salad." },
          { time: "Post-Workout", title: "Boiled Eggs & Fruit", desc: "3–4 boiled eggs + 1 banana or roasted chana before/after training." },
          { time: "Dinner", title: "Tandoori Chicken / Fish", desc: "180g tandoori chicken or grilled fish with 2 rotis & stir-fried veggies." },
        ],
        bulk: [
          { time: "Breakfast", title: "4 Eggs + Peanut Butter Oats", desc: "4 whole eggs + 70g oats in 300ml milk with 1.5 tbsp peanut butter & 1 banana." },
          { time: "Lunch", title: "Chicken & Rice Power Bowl", desc: "200g chicken breast/thigh, 1.5 cups rice, 1 bowl dal & 1 bowl curd." },
          { time: "Post-Workout", title: "Whey / Egg Whites & Banana", desc: "1 scoop whey (or 5 egg whites) + 2 bananas + handful of almonds/cashews." },
          { time: "Dinner", title: "Chicken / Fish & Rotis", desc: "200g grilled chicken or fish with 3 rotis, dal & mixed vegetables." },
        ],
      },
    };

    function renderDietPreview(goal) {
      if (!dietMealGrid) return;
      const goalNames = { cut: "Fat Loss", maintain: "Maintain Weight", bulk: "Muscle Gain" };
      if (dietGoalLabel) dietGoalLabel.textContent = goalNames[goal] || "Muscle Gain";
      const meals = (DIET_PLANS[activeDiet] && DIET_PLANS[activeDiet][goal]) || DIET_PLANS.veg.bulk;
      dietMealGrid.innerHTML = meals
        .map(
          (m) => `
          <div class="meal-item">
            <span class="meal-time">${m.time}</span>
            <h4>${m.title}</h4>
            <p>${m.desc}</p>
          </div>`
        )
        .join("");
    }

    dietTabs.forEach((btn) => {
      btn.addEventListener("click", () => {
        dietTabs.forEach((b) => b.classList.remove("active"));
        btn.classList.add("active");
        activeDiet = btn.dataset.diet || "veg";
        renderDietPreview(document.getElementById("bmiGoal").value);
      });
    });

    bmiForm.addEventListener("submit", (e) => {
      e.preventDefault();
      calcBMI();
    });
    bmiForm.querySelectorAll("input, select").forEach((el) => {
      el.addEventListener("input", calcBMI);
      el.addEventListener("change", calcBMI);
    });
    calcBMI();
  }

  // Dropdown menu toggle on click (for touch/mobile)
  document.querySelectorAll(".nav-drop-btn").forEach((btn) => {
    btn.addEventListener("click", (e) => {
      e.stopPropagation();
      btn.closest(".nav-dropdown").classList.toggle("open");
    });
  });
  document.addEventListener("click", () => {
    document.querySelectorAll(".nav-dropdown.open").forEach((d) => d.classList.remove("open"));
  });

  // FAQ Accordion
  document.querySelectorAll(".faq-q").forEach((btn) => {
    btn.addEventListener("click", () => {
      const item = btn.closest(".faq-item");
      const isOpen = item.classList.toggle("open");
      btn.setAttribute("aria-expanded", String(isOpen));
      const icon = btn.querySelector(".faq-icon");
      if (icon) icon.textContent = isOpen ? "−" : "+";
    });
  });

  // Floating WhatsApp Chat Button (all pages)
  if (!document.querySelector(".wa-float")) {
    const waFloat = document.createElement("a");
    waFloat.className = "wa-float";
    waFloat.href =
      `https://wa.me/${SITE_PROFILE.whatsapp}?text=` +
      encodeURIComponent(`Hi ${SITE_PROFILE.gym_name}! I'd like to enquire about membership & trial sessions.`);
    waFloat.target = "_blank";
    waFloat.rel = "noopener";
    waFloat.setAttribute("aria-label", "Chat on WhatsApp");
    waFloat.innerHTML = `
      <svg viewBox="0 0 24 24" aria-hidden="true">
        <path d="M12.04 2C6.58 2 2.13 6.45 2.13 11.91c0 1.75.46 3.45 1.32 4.95L2 22l5.25-1.38c1.45.79 3.08 1.21 4.79 1.21 5.46 0 9.91-4.45 9.91-9.91S17.5 2 12.04 2zm5.8 14.08c-.24.68-1.41 1.3-1.95 1.38-.5.08-1.13.11-1.82-.11-.42-.13-.96-.31-1.66-.61-2.92-1.26-4.82-4.2-4.97-4.4-.15-.2-1.19-1.58-1.19-3.02 0-1.44.75-2.15 1.02-2.44.27-.29.59-.36.79-.36h.57c.18 0 .43-.07.67.51.24.59.82 2.02.89 2.17.07.15.12.32.02.52-.1.2-.15.32-.3.5-.15.17-.31.39-.45.52-.15.15-.3.31-.13.61.17.3.77 1.27 1.65 2.06 1.14 1.01 2.09 1.33 2.39 1.48.3.15.47.12.64-.08.17-.2.74-.86.94-1.16.2-.3.4-.25.67-.15.27.1 1.72.81 2.01.96.3.15.49.22.56.34.07.12.07.7-.17 1.38z"/>
      </svg>
      <span>WhatsApp Us</span>
    `;
    document.body.appendChild(waFloat);
  }

  // Footer Visitor Counter (PHP MySQL/JSON backend with localStorage fallback)
  const footerBottom = document.querySelector(".footer-bottom");
  if (footerBottom) {
    const counterEl = document.createElement("span");
    counterEl.className = "visit-counter";
    footerBottom.appendChild(counterEl);

    const renderCount = (u, t) => {
      counterEl.innerHTML = `Unique Visitors: <strong>${Number(u).toLocaleString()}</strong> &middot; Total Visits: <strong>${Number(t).toLocaleString()}</strong>`;
    };

    const pageName = location.pathname.split("/").pop() || "index.html";
    fetch(`visitor.php?p=${encodeURIComponent(pageName)}`, { cache: "no-store" })
      .then((r) => (r.ok ? r.json() : Promise.reject()))
      .then((d) => {
        if (d && typeof d.unique_visitors === "number") {
          renderCount(d.unique_visitors, d.total_views || d.unique_visitors);
        } else {
          throw new Error("Invalid visitor response");
        }
      })
      .catch(() => {
        let totalVisits = parseInt(localStorage.getItem("fitz_total_visits") || "0", 10) + 1;
        localStorage.setItem("fitz_total_visits", String(totalVisits));
        let uniqueVisitors = parseInt(localStorage.getItem("fitz_unique_visitors") || "0", 10);
        if (!localStorage.getItem("fitz_visitor_seen")) {
          uniqueVisitors += 1;
          localStorage.setItem("fitz_unique_visitors", String(uniqueVisitors));
          localStorage.setItem("fitz_visitor_seen", "1");
        }
        renderCount(uniqueVisitors, totalVisits);
      });
  }

  // Free 7-Day Diet Chart Popup (Coach Shyam)
  if (!sessionStorage.getItem("fitz_diet_popup_closed")) {
    const dietModal = document.createElement("div");
    dietModal.className = "diet-modal";
    dietModal.id = "dietModal";
    dietModal.setAttribute("role", "dialog");
    dietModal.setAttribute("aria-modal", "true");
    dietModal.setAttribute("aria-labelledby", "dietModalTitle");
    dietModal.innerHTML = `
      <div class="diet-card">
        <button type="button" class="diet-close" id="dietModalClose" aria-label="Close popup">&times;</button>
        <span class="eyebrow">Free for Bhilai Visitors</span>
        <h2 id="dietModalTitle">Get a Free 7-Day Diet Chart</h2>
        <p>Drop your name &amp; WhatsApp number &mdash; ${SITE_PROFILE.owner_name} will send a starter fat-loss or muscle-gain plan.</p>
        <form id="dietPopupForm">
          <input type="text" id="dietName" placeholder="Your Name" required />
          <input type="tel" id="dietPhone" inputmode="numeric" maxlength="10" pattern="[0-9]{10}" title="Enter a valid 10-digit mobile number" placeholder="10-Digit WhatsApp Number" required />
          <small id="dietPhoneErr" class="phone-err" style="display:none;color:#ef4444;font-size:.78rem;margin:-4px 0 8px"></small>
          <button type="submit" class="btn btn-primary btn-full">GET DIET CHART &rarr;</button>
        </form>
      </div>
    `;
    document.body.appendChild(dietModal);

    const closeDietModal = () => {
      dietModal.classList.remove("open");
      sessionStorage.setItem("fitz_diet_popup_closed", "1");
    };

    document.getElementById("dietModalClose").addEventListener("click", closeDietModal);
    dietModal.addEventListener("click", (e) => {
      if (e.target === dietModal) closeDietModal();
    });
    document.addEventListener("keydown", (e) => {
      if (e.key === "Escape" && dietModal.classList.contains("open")) {
        closeDietModal();
      }
    });

    const dietForm = document.getElementById("dietPopupForm");
    const dietNameEl = document.getElementById("dietName");
    const dietPhoneEl = document.getElementById("dietPhone");
    const dietPhoneCtrl = bindTenDigitPhone(dietPhoneEl, document.getElementById("dietPhoneErr"));
    const getDietPayload = () => ({
      type: "7-Day Diet Chart",
      name: (dietNameEl?.value || "").trim(),
      phone: (dietPhoneEl?.value || "").trim(),
      goal: "Starter Diet Plan",
      branch: SITE_PROFILE.short_address || "Smriti Nagar, Bhilai",
      page: location.pathname.split("/").pop() || "index.html",
    });
    const dietDraftCtrl = attachLiveDraft(dietForm, "fitz_diet_draft_id", getDietPayload);

    dietForm.addEventListener("submit", (e) => {
      e.preventDefault();
      if (!dietPhoneCtrl.validate()) return;
      const p = getDietPayload();
      dietDraftCtrl.submitFinal(p);
      const msg = `Hi ${SITE_PROFILE.owner_name}! My name is ${p.name} (WhatsApp: ${p.phone}). Please send me the Free 7-Day Diet Chart (fat-loss or muscle-gain starter plan).`;
      window.open(`https://wa.me/${SITE_PROFILE.whatsapp}?text=${encodeURIComponent(msg)}`, "_blank", "noopener");
      closeDietModal();
    });

    setTimeout(() => {
      if (!sessionStorage.getItem("fitz_diet_popup_closed")) {
        dietModal.classList.add("open");
      }
    }, 18000);
  }

  // Ask Anything Floating Assistant (all pages)
  if (!document.querySelector(".ask-float")) {
    const askBtn = document.createElement("button");
    askBtn.type = "button";
    askBtn.className = "ask-float";
    askBtn.setAttribute("aria-label", "Ask Anything");
    askBtn.innerHTML = `
      <svg viewBox="0 0 24 24" aria-hidden="true">
        <path d="M12 2C6.48 2 2 5.92 2 10.75c0 2.75 1.46 5.21 3.76 6.84L4.5 22l4.38-2.31c.99.27 2.04.41 3.12.41 5.52 0 10-3.92 10-8.75S17.52 2 12 2zm1 13h-2v-2h2v2zm1.07-5.75l-.9.92C12.45 10.9 12 11.5 12 13h-2v-.5c0-1.1.45-2.1 1.17-2.83l1.24-1.26c.37-.36.59-.86.59-1.41 0-1.1-.9-2-2-2s-2 .9-2 2H7c0-2.21 1.79-4 4-4s4 1.79 4 4c0 .88-.36 1.68-.93 2.25z"/>
      </svg>
      <span>Ask Anything</span>
    `;

    const askDrawer = document.createElement("div");
    askDrawer.className = "ask-drawer";
    askDrawer.id = "askDrawer";
    askDrawer.setAttribute("role", "dialog");
    askDrawer.setAttribute("aria-label", "Ask Fitz Techno Gym");
    askDrawer.innerHTML = `
      <div class="ask-head">
        <strong>Ask Fitz Techno Gym</strong>
        <button type="button" class="ask-close" id="askClose" aria-label="Close">&times;</button>
      </div>
      <div class="ask-messages" id="askMessages">
        <div class="ask-msg bot">Hi! Ask anything about timings, fees, location, equipment, or trainers at Fitz Techno Gym, Smriti Nagar, Bhilai.</div>
      </div>
      <div class="ask-chips">
        <button type="button" class="ask-chip" data-q="What are the gym timings?">Timings</button>
        <button type="button" class="ask-chip" data-q="Where is the gym located?">Location</button>
        <button type="button" class="ask-chip" data-q="What are the membership fees?">Fees &amp; Plans</button>
        <button type="button" class="ask-chip" data-q="What equipment and programs do you offer?">Equipment</button>
      </div>
      <form class="ask-form" id="askForm">
        <input type="text" id="askInput" placeholder="Type your question..." required />
        <button type="submit" class="btn btn-primary btn-sm">Ask</button>
      </form>
    `;

    document.body.appendChild(askBtn);
    document.body.appendChild(askDrawer);

    const askMessages = document.getElementById("askMessages");
    const askInput = document.getElementById("askInput");
    const askClose = document.getElementById("askClose");

    const getReply = (q) => {
      const t = q.toLowerCase();
      if (/time|timing|hour|open|close|morning|evening|shift/.test(t)) {
        return `Morning shift: ${SITE_PROFILE.morning_hours}. Evening shift: ${SITE_PROFILE.evening_hours} (Mon–Sat). Call ${SITE_PROFILE.phone_display} for Sunday/holiday hours.`;
      }
      if (/where|address|location|map|sangam|smriti|park/.test(t)) {
        return `We're at ${SITE_PROFILE.address} (Plus Code: ${SITE_PROFILE.plus_code}). Two-wheeler & car parking is available nearby.`;
      }
      if (/fee|price|cost|plan|month|quarter|year|rate|trial/.test(t)) {
        const planText = SITE_PLANS.length
          ? SITE_PLANS.map((p) => `${p.title}: ${formatPlanPrice(p.price)}${p.subtitle ? " " + p.subtitle : ""}`).join(" · ")
          : "Monthly, Quarterly, Half-Yearly, and Annual plans are available";
        return `${planText} (1-on-1 personal training extra). Message us on WhatsApp (${SITE_PROFILE.phone_display}) for today's offer!`;
      }
      if (/equip|machine|crossfit|boxing|hiit|cardio|treadmill|row|airbike|ac|unisex|trainer|coach/.test(t)) {
        return "We're a fully AC unisex gym with K11 certified coaches, squat racks, free weights, treadmills, stationary bikes, AirBike, rowing machine, battle ropes, and boxing bags.";
      }
      const waLink = `https://wa.me/${SITE_PROFILE.whatsapp}?text=${encodeURIComponent(`Hi ${SITE_PROFILE.gym_name}! Question: ` + q)}`;
      return `Great question! For exact details, <a href="${waLink}" target="_blank" rel="noopener" style="color:var(--accent);font-weight:500;">chat with Coach on WhatsApp &rarr;</a> or call ${SITE_PROFILE.phone_display}.`;
    };

    const handleQuestion = (q) => {
      if (!q) return;
      const u = document.createElement("div");
      u.className = "ask-msg user";
      u.textContent = q;
      askMessages.appendChild(u);

      const replyHtml = getReply(q);
      const matched = !replyHtml.includes("chat with Coach on WhatsApp");
      fetch("chat_log.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        keepalive: true,
        body: JSON.stringify({
          question: q,
          matched,
          page: location.pathname.split("/").pop() || "index.html",
        }),
      }).catch(() => {});

      const b = document.createElement("div");
      b.className = "ask-msg bot";
      b.innerHTML = replyHtml;
      askMessages.appendChild(b);
      askMessages.scrollTop = askMessages.scrollHeight;
    };

    askBtn.addEventListener("click", () => {
      const open = askDrawer.classList.toggle("open");
      if (open) askInput.focus();
    });
    askClose.addEventListener("click", () => askDrawer.classList.remove("open"));
    document.addEventListener("keydown", (e) => {
      if (e.key === "Escape" && askDrawer.classList.contains("open")) {
        askDrawer.classList.remove("open");
      }
    });

    askDrawer.querySelectorAll(".ask-chip").forEach((chip) => {
      chip.addEventListener("click", () => handleQuestion(chip.dataset.q));
    });

    document.getElementById("askForm").addEventListener("submit", (e) => {
      e.preventDefault();
      const q = askInput.value.trim();
      if (!q) return;
      askInput.value = "";
      handleQuestion(q);
    });
  }

  // Live Corner Clock (bottom-left)
  if (!document.getElementById("siteLiveClock")) {
    const clk = document.createElement("div");
    clk.id = "siteLiveClock";
    clk.className = "live-clock-corner";
    clk.setAttribute("aria-live", "off");
    clk.innerHTML = '<span class="live-clock-dot"></span><span id="siteClockText"></span>';
    document.body.appendChild(clk);
    const clkTxt = document.getElementById("siteClockText");
    const tickSiteClock = () => {
      const now = new Date();
      clkTxt.textContent = now.toLocaleTimeString("en-IN", { hour: "2-digit", minute: "2-digit", second: "2-digit", hour12: true })
        + " · " + now.toLocaleDateString("en-IN", { weekday: "short", day: "2-digit", month: "short" });
    };
    tickSiteClock();
    setInterval(tickSiteClock, 1000);
  }

  // Super Admin Frontend Feature Toggles (0ms cache + live sync from features.php)
  const applySiteFeatures = (f) => {
    if (!f || typeof f !== "object") return;
    const chatOn = f.site_chat !== false;
    const bookOn = f.site_booking !== false;
    const clockOn = f.site_clock !== false;
    const askBtnEl = document.querySelector(".ask-float");
    const askDrwEl = document.getElementById("askDrawer");
    if (askBtnEl) askBtnEl.style.display = chatOn ? "" : "none";
    if (askDrwEl && !chatOn) askDrwEl.classList.remove("open");
    const dietEl = document.getElementById("dietModal");
    if (dietEl && !bookOn) {
      dietEl.classList.remove("open");
      dietEl.style.display = "none";
      sessionStorage.setItem("fitz_diet_popup_closed", "1");
    }
    const clkEl = document.getElementById("siteLiveClock");
    if (clkEl) clkEl.style.display = clockOn ? "" : "none";
  };
  try {
    const cf = JSON.parse(localStorage.getItem("ftg_site_features_cache") || "null");
    if (cf && cf.flags) applySiteFeatures(cf.flags);
  } catch (e) {}
  if (location.protocol !== "file:") {
    fetch("features.php?t=" + Date.now(), { cache: "no-store" })
      .then((r) => (r.ok ? r.json() : null))
      .then((d) => {
        if (!d || !d.flags) return;
        try { localStorage.setItem("ftg_site_features_cache", JSON.stringify(d)); } catch (e) {}
        applySiteFeatures(d.flags);
      })
      .catch(() => {});
  }

  // Register Service Worker for offline/repeat-visit caching on mobile & desktop
  if ("serviceWorker" in navigator) {
    navigator.serviceWorker.register("sw.js").catch(() => {});
  }
});
