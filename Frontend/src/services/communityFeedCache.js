// Cache sementara beranda komunitas (2 menit) supaya kembali dari detail posting
// atau pindah tab tidak memuat ulang dari halaman 1.
const TTL = 2 * 60 * 1000;
const store = new Map();

export function getFeed(id) {
  const key = String(id);
  const feed = store.get(key);
  if (!feed) return null;
  if (Date.now() - feed.at > TTL) {
    store.delete(key);
    return null;
  }
  return feed;
}

export function setFeed(id, data) {
  store.set(String(id), { ...data, at: Date.now() });
}

// Ubah satu posting di cache (mis. jumlah komentar bertambah di halaman detail)
export function patchFeedPost(id, postId, patch) {
  const feed = store.get(String(id));
  if (!feed) return;
  feed.posts = feed.posts.map((p) =>
    p.id === postId ? { ...p, ...patch } : p,
  );
}

// Buang satu posting dari cache (mis. setelah dihapus admin)
export function removeFeedPost(id, postId) {
  const feed = store.get(String(id));
  if (!feed) return;
  feed.posts = feed.posts.filter((p) => p.id !== postId);
}
