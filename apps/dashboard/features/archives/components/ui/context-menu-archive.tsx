"use client";

import {
  ContextMenu,
  ContextMenuContent,
  ContextMenuItem,
  ContextMenuTrigger,
} from "@repo/ui/context-menu";
import { TableCell, TableRow } from "@repo/ui/table";
import { flexRender, Row } from "@tanstack/react-table";
import { Eye, RotateCcw } from "lucide-react";
import { useState } from "react";
import { useAuth } from "@/features/auth/hooks/use-auth";
import { resolveDocumentStatus } from "@/features/documents/types/document-status";
import { DeleteArchiveModal } from "./delete-archive-modal";
import { DownloadArchiveModal } from "./download-archive-modal";
import { RevokeVerificationModal } from "./revoke-verification-modal";
import { ViewArchiveModal } from "./view-archive-modal";

export const ContextMenuArchive = ({ row }: { row: Row<ArchiveDocument> }) => {
  const [isViewOpen, setIsViewOpen] = useState(false);
  const [isRevokeOpen, setIsRevokeOpen] = useState(false);

  const { user } = useAuth();
  const canRevoke =
    user?.role?.toLowerCase() === "manager" &&
    resolveDocumentStatus(row.original.status) === "verified";

  return (
    <>
      <ContextMenu>
        <ContextMenuTrigger
          render={(triggerProps) => (
            <TableRow
              {...triggerProps}
              data-state={row.getIsSelected() ? "selected" : undefined}
            >
              {row.getVisibleCells().map((cell) => (
                <TableCell key={cell.id} align="center">
                  {flexRender(cell.column.columnDef.cell, cell.getContext())}
                </TableCell>
              ))}
            </TableRow>
          )}
        />
        <ContextMenuContent className="grid gap-2">
          <ContextMenuItem onClick={() => setIsViewOpen(true)}>
            <Eye /> Lihat Detail
          </ContextMenuItem>
          {canRevoke && (
            <ContextMenuItem onClick={() => setIsRevokeOpen(true)}>
              <RotateCcw /> Batalkan Verifikasi
            </ContextMenuItem>
          )}
          <ContextMenuItem>
            <DownloadArchiveModal id={row.original.id} />
          </ContextMenuItem>
          <ContextMenuItem>
            <DeleteArchiveModal id={row.original.id} />
          </ContextMenuItem>
        </ContextMenuContent>
      </ContextMenu>

      <ViewArchiveModal
        id={row.original.id}
        open={isViewOpen}
        onOpenChange={setIsViewOpen}
        showTrigger={false}
      />

      <RevokeVerificationModal
        id={row.original.id}
        fileName={row.original.file_name}
        open={isRevokeOpen}
        onOpenChange={setIsRevokeOpen}
      />
    </>
  );
};
