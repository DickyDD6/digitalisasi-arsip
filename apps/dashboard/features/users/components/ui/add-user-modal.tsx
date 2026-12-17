"use client";

import { useAppForm } from "@/shared/components/forms/form-context";
import {
  AddUserForm,
  AddUserFormOpts,
} from "@/shared/components/forms/form/users/add-user-form";
import { Button } from "@repo/ui/button";
import {
  Dialog,
  DialogClose,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from "@repo/ui/dialog";
import { useUserCreate } from "@/features/users/hooks/use-user-create";
import { isAxiosError } from "axios";
import { UserRoundPlus } from "lucide-react";
import { useEffect, useState } from "react";
import { toast } from "sonner";

export const AddUserModal = () => {
  const [open, setOpen] = useState(false);
  const { mutateAsync, isPaused } = useUserCreate();

  const form = useAppForm({
    ...AddUserFormOpts,
    onSubmit: async ({ value }) => {
      await mutateAsync(value, {
        onSuccess: () => {
          toast.success("Pengguna berhasil ditambahkan ke sistem.", {
            description: "Periksa kembali data pengguna dalam tabel.",
          });
          setOpen(false);
        },
        onError: (err) => {
          if (isAxiosError(err)) {
            switch (err.response?.status) {
              case 400:
                toast.error("Data tidak valid", {
                  description: "Pastikan semua field diisi dengan benar.",
                });
                break;
              case 422:
                if (err.response?.data.errors?.email) {
                  toast.error("Email sudah digunakan", {
                    description: err.response?.data.message,
                  });
                }
                break;
              case 500:
                toast.error("Kesalahan server", {
                  description:
                    "Terjadi kesalahan pada server. Coba lagi nanti.",
                });
                break;
              default:
                toast.error("Gagal menyimpan data pengguna", {
                  description:
                    "Terjadi kesalahan saat menyimpan data pengguna.",
                });
                break;
            }
          }
        },
      });
    },
  });

  useEffect(() => {
    if (isPaused) {
      toast.warning("Permintaan Ditunda", {
        description: "Akan dilanjutkan ketika koneksi kembali",
        duration: Infinity,
        id: "paused-mutation",
      });
    } else {
      toast.dismiss("paused-mutation");
    }
  }, [isPaused]);

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger render={<Button />}>
        <UserRoundPlus />
        Tambah Pengguna
      </DialogTrigger>

      <DialogContent>
        <DialogHeader>
          <DialogTitle>Tambah Pengguna</DialogTitle>
          <DialogDescription>
            Menambah Pengguna baru ke sistem.
          </DialogDescription>
        </DialogHeader>

        <AddUserForm form={form} />

        <DialogFooter>
          <DialogClose render={<Button variant="outline" />}>
            Batal
          </DialogClose>

          <form.AppForm>
            <form.SubmitButton label="Tambah Pengguna" />
          </form.AppForm>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
};
