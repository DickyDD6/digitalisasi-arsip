"use client";

import { Button } from "@repo/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@repo/ui/dropdown-menu";
import { Row } from "@tanstack/react-table";
import { Eye, MoreHorizontal } from "lucide-react";
import { useState } from "react";
import { DeleteArchiveModal } from "./delete-archive-modal";
import { DownloadArchiveModal } from "./download-archive-modal";
import { ViewArchiveModal } from "./view-archive-modal";

export const ActionDropdownArchive = ({
  row,
}: {
  row: Row<ArchiveDocument>;
}) => {
  const [isViewOpen, setIsViewOpen] = useState(false);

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
    </>
  );
};
