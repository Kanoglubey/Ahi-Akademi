// Ahi Akademi servis çalışanı: siteyi telefona "uygulama" olarak kurulabilir yapar.
// Yalnızca sabit dosyaları (stil, betik, simge) önbelleğe alır; sayfalar ve kişisel
// veriler her zaman sunucudan gelir, önbelleğe yazılmaz.
const ONBELLEK = 'ahi-sabit-v1';

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (olay) => {
    olay.waitUntil(
        caches.keys()
            .then((adlar) => Promise.all(adlar.filter((a) => a !== ONBELLEK).map((a) => caches.delete(a))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (olay) => {
    const istek = olay.request;
    if (istek.method !== 'GET') return;
    const adres = new URL(istek.url);
    if (adres.origin !== location.origin) return;
    if (!/\.(css|js|png|jpe?g|svg|webp|woff2?)$/.test(adres.pathname)) return;
    // Önce ağ: dosya değiştiyse yenisi gelir; ağ yoksa önbellekteki kullanılır.
    olay.respondWith(
        fetch(istek)
            .then((yanit) => {
                if (yanit.ok) {
                    const kopya = yanit.clone();
                    caches.open(ONBELLEK).then((o) => o.put(istek, kopya));
                }
                return yanit;
            })
            .catch(() => caches.match(istek))
    );
});
