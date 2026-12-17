"use client";

import { Button } from "@repo/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@repo/ui/dropdown-menu";
import { Row } from "@tanstack/react-table";
import { MoreHorizontal, Pencil, Trash2 } from "lucide-react";
import { useState } from "react";
import { DeleteUserModal } from "./delete-user-modal";
import { EditUserModal } from "./edit-user-modal";

export const ActionDropdownUser = ({ row }: { row: Row<User> }) => {
  const [isEditOpen, setIsEditOpen] = useState(false);
  const [isDeleteOpen, setIsDeleteOpen] = useState(false);
  const isManager = row.original.role === "manager";

  return (
    <>
      <DropdownMenu>
        <DropdownMenuTrigger
          render={<Button variant="ghost" className="h-8 w-8 p-0" />}
        >
          <MoreHorizontal className="h-4 w-4" />
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" className="grid gap-2">
          <DropdownMenuItem onClick={() => setIsEditOpen(true)}>
            <Pencil /> Edit
          </DropdownMenuItem>
          <DropdownMenuItem
            variant="destructive"
            disabled={isManager}
            onClick={() => setIsDeleteOpen(true)}
          >
            <Trash2 /> Hapus Pengguna
          </DropdownMenuItem>
        </DropdownMenuContent>
      </DropdownMenu>

      {isEditOpen && (
        <EditUserModal
          id={row.original.id}
          open={isEditOpen}
          onOpenChange={setIsEditOpen}
          showTrigger={false}
        />
      )}

      <DeleteUserModal
        id={row.original.id}
        open={isDeleteOpen}
        onOpenChange={setIsDeleteOpen}
        showTrigger={false}
      />
    </>
  );
};
