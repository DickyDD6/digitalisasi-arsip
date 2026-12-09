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
  PENDING: "Menunggu Verifikasi",
  VERIFIED: "Diverifikaksi",
  REJECTED: "Menunggu Verifikasi",
} as const;

// The API filters `status` on the exact enum value, not the Title Case label.
export const ARCHIVE_STATUS_FILTER_OPTIONS = [
  { value: "menunggu verifikasi", label: "Menunggu Verifikasi" },
  { value: "terverifikasi", label: "Terverifikasi" },
  { value: "tidak terverifikasi", label: "Tidak Terverifikasi" },
] as const;
