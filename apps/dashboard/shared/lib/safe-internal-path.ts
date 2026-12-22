const INTERNAL_ORIGIN = "https://arsip.internal.invalid";
const CONTROL_OR_BACKSLASH = /[\u0000-\u001f\u007f\\]/;

/**
 * Hanya izinkan path internal (origin sama dengan origin aplikasi).
 * URL eksternal, "//host", backslash, karakter kontrol, dan encoded
 * separator yang dapat menjadi URL eksternal ditolak.
 */
export function safeInternalPath(value: unknown, fallback: string): string {
  if (typeof value !== "string" || value === "") return fallback;
  if (CONTROL_OR_BACKSLASH.test(value)) return fallback;
  if (!value.startsWith("/") || value.startsWith("//")) return fallback;

  // Periksa path mentah setelah decoding sebelum normalisasi URL.
  const rawPath = value.split(/[?#]/, 1)[0];
  let decodedRawPath: string;
  try {
    decodedRawPath = decodeURIComponent(rawPath);
  } catch {
    return fallback;
  }

  if (!decodedRawPath.startsWith("/") || decodedRawPath.startsWith("//")) {
    return fallback;
  }
  if (CONTROL_OR_BACKSLASH.test(decodedRawPath)) return fallback;
  if (decodedRawPath.split("/").includes("..")) return fallback;

  let url: URL;
  try {
    url = new URL(value, INTERNAL_ORIGIN);
  } catch {
    return fallback;
  }

  // Validasi berbasis origin: path relatif harus tetap di origin internal.
  if (url.origin !== INTERNAL_ORIGIN) return fallback;

  let decodedPath: string;
  try {
    decodedPath = decodeURIComponent(url.pathname);
  } catch {
    return fallback;
  }

  if (!decodedPath.startsWith("/") || decodedPath.startsWith("//")) {
    return fallback;
  }
  if (CONTROL_OR_BACKSLASH.test(decodedPath)) return fallback;
  if (decodedPath.split("/").includes("..")) return fallback;

  return `${url.pathname}${url.search}${url.hash}`;
}
