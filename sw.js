const CACHE_NAME = "fitz-techno-v2";
const CORE_ASSETS = [
  "./",
  "index.html",
  "about.html",
  "programs.html",
  "plans.html",
  "equipment.html",
  "gallery.html",
  "videos.html",
  "bmi.html",
  "reviews.html",
  "faq.html",
  "contact.html",
  "styles.css",
  "script.js",
  "media-data.js",
  "image/fitz-techno-gym-smriti-nagar-bhilai-gyms-6z7p33gr7i.jpg",
  "image/gmaps_photo_1.jpg"
];

self.addEventListener("install", (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => cache.addAll(CORE_ASSETS)).then(() => self.skipWaiting())
  );
});

self.addEventListener("activate", (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.filter((k) => k !== CACHE_NAME).map((k) => caches.delete(k)))
    ).then(() => self.clients.claim())
  );
});

self.addEventListener("fetch", (event) => {
  const req = event.request;
  if (req.method !== "GET") return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;

  // Never cache PHP endpoints, admin dashboard, or range-streamed videos
  if (url.pathname.endsWith(".php") || url.pathname.endsWith(".mp4") || req.headers.has("range")) {
    return;
  }

  // Cache-first for images, stale-while-revalidate for HTML/CSS/JS
  const isImage = /\.(jpg|jpeg|png|webp|gif|svg|ico)$/i.test(url.pathname);
  if (isImage) {
    event.respondWith(
      caches.match(req).then((cached) => {
        if (cached) return cached;
        return fetch(req).then((res) => {
          if (res && res.status === 200) {
            const copy = res.clone();
            caches.open(CACHE_NAME).then((c) => c.put(req, copy));
          }
          return res;
        });
      })
    );
    return;
  }

  event.respondWith(
    fetch(req)
      .then((res) => {
        if (res && res.status === 200) {
          const copy = res.clone();
          caches.open(CACHE_NAME).then((c) => c.put(req, copy));
        }
        return res;
      })
      .catch(() => caches.match(req))
  );
});
