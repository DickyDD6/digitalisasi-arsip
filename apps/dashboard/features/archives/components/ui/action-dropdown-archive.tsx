"use client";

import { Button } from "@repo/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@repo/ui/dropdown-menu";
import { Row } from "@tanstack/react-table";
import { Eye, MoreHorizontal, Pencil, RotateCcw } from "lucide-react";
import { useState } from "react";
import { useAuth } from "@/features/auth/hooks/use-auth";
import { resolveDocumentStatus } from "@/features/documents/types/document-status";
import { DeleteArchiveModal } from "./delete-archive-modal";
import { DownloadArchiveModal } from "./download-archive-modal";
import { EditMetadataModal } from "./edit-metadata-modal";
import { RevokeVerificationModal } from "./revoke-verification-modal";
import { ViewArchiveModal } from "./view-archive-modal";

export const ActionDropdownArchive = ({
  row,
}: {
  row: Row<ArchiveDocument>;
}) => {
  const [isViewOpen, setIsViewOpen] = useState(false);
  const [isRevokeOpen, setIsRevokeOpen] = useState(false);
  const [isEditOpen, setIsEditOpen] = useState(false);

  const { user } = useAuth();
  const canRevoke =
    user?.role?.toLowerCase() === "manager" &&
    resolveDocumentStatus(row.original.status) === "verified";
  // Manager boleh mengubah semua dokumen. Uploader hanya dokumen ditolak
  // miliknya sendiri, dan API yang menegakkan kepemilikan itu.
  const canEditMetadata =
    user?.role?.toLowerCase() === "manager" ||
    (user?.role?.toLowerCase() === "uploader" &&
      resolveDocumentStatus(row.original.status) === "rejected");

  return (
    <>
      <DropdownMenu>
        <DropdownMenuTrigger render={<Button variant="ghost" size="icon-sm" />}>
          <MoreHorizontal className="h-4 w-4" />
        </DropdownMenuTrigger>
        <DropdownMenuContent className="grid gap-2">
          <DropdownMenuItem onClick={() => setIsViewOpen(true)}>
            <Eye /> Lihat Detail
          </DropdownMenuItem>
          {canEditMetadata && (
            <DropdownMenuItem onClick={() => setIsEditOpen(true)}>
              <Pencil /> Ubah Metadata
            </DropdownMenuItem>
          )}
          {canRevoke && (
            <DropdownMenuItem onClick={() => setIsRevokeOpen(true)}>
              <RotateCcw /> Batalkan Verifikasi
            </DropdownMenuItem>
          )}
          <DropdownMenuItem>
            <DownloadArchiveModal id={row.original.id} />
          </DropdownMenuItem>
          <DropdownMenuItem>
            <DeleteArchiveModal id={row.original.id} />
          </DropdownMenuItem>
        </DropdownMenuContent>
      </DropdownMenu>

      <ViewArchiveModal
        id={row.original.id}
        open={isViewOpen}
        onOpenChange={setIsViewOpen}
        showTrigger={false}
      />

      {isEditOpen && (
        <EditMetadataModal
          document={row.original}
          open={isEditOpen}
          onOpenChange={setIsEditOpen}
        />
      )}

      <RevokeVerificationModal
        id={row.original.id}
        fileName={row.original.file_name}
        open={isRevokeOpen}
        onOpenChange={setIsRevokeOpen}
      />
    </>
  );
};
