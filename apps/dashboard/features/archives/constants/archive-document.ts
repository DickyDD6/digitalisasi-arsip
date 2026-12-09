export const ARCHIVE_DOCUMENT_TYPE: Record<
  ArchiveDocumentTypeKey,
  ArchiveDocumentType
> = {
  GRADE: "Nilai",
  CERTIFICATE: "Ijazah",
  TRANSCRIPT: "Transkrip",
  SIDANG: "Berita Acara Sidang",
} as const;

export const ARCHIVE_DOCUMENT_STATUS: Record<
  ArchiveDocumentStatusKey,
  ArchiveDocumentStatus
> = {
  "menunggu verifikasi": "Menunggu Verifikasi",
  terverifikasi: "Terverifikasi",
  "tidak terverifikasi": "Tidak Terverifikasi",
} as const;

// The API filters `status` on the exact enum value, not the Title Case label.
export const ARCHIVE_STATUS_FILTER_OPTIONS = [
  { value: "menunggu verifikasi", label: "Menunggu Verifikasi" },
  { value: "terverifikasi", label: "Terverifikasi" },
  { value: "tidak terverifikasi", label: "Tidak Terverifikasi" },
] as const;

export function getArchiveDocumentStatusLabel(status: unknown): string {
  const raw = String(status ?? "").trim();
  const normalized = raw.toLowerCase();
  const known = ARCHIVE_DOCUMENT_STATUS[normalized as ArchiveDocumentStatusKey];

  if (known) return known;
  if (normalized.includes("tidak") || normalized.includes("reject")) {
    return "Tidak Terverifikasi";
  }
  if (normalized.includes("terverifikasi") || normalized.includes("verified")) {
    return "Terverifikasi";
  }
  if (normalized.includes("menunggu") || normalized.includes("pending")) {
    return "Menunggu Verifikasi";
  }

  return raw || "-";
}
