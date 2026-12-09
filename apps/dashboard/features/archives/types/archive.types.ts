export interface ArchiveListParams {
  page?: number;
  per_page?: number;
  search?: string;
  status?: string;
  document_type?: string;
  mata_kuliah?: string;
  tahun_ajaran?: string;
  sort_by?: string;
  sort_direction?: "asc" | "desc";
}

export type ArchiveListResponse = ApiResponse<ArchiveDocument[]>;

export interface TrashedListParams {
  page?: number;
  per_page?: number;
  search?: string;
  document_type?: string;
}

export interface TrashedDocument extends ArchiveDocument {
  /** Waktu dokumen dipindah ke tempat sampah. */
  deleted_at: string | null;
}

export interface TrashedListResponse {
  message: string;
  data: TrashedDocument[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
  };
}
