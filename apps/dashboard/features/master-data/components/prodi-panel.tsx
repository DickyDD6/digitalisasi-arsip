"use client";

import { useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { isAxiosError } from "axios";
import { GraduationCap, Loader2, Plus } from "lucide-react";
import { toast } from "sonner";
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@repo/ui/card";
import { Badge } from "@repo/ui/badge";
import { Button } from "@repo/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from "@repo/ui/dialog";
import { Field, FieldLabel } from "@repo/ui/field";
import { Input } from "@repo/ui/input";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@repo/ui/select";
import { Skeleton } from "@repo/ui/skeleton";
import { masterDataQueries } from "../queries/master-data.queries";
import { useCreateProdi } from "../hooks/use-create-prodi";

const DEGREE_OPTIONS = ["S1", "S2", "S3", "D3", "D4"];

export function ProdiPanel() {
  const prodisQuery = useQuery(masterDataQueries.prodis());
  const prodis = prodisQuery.data ?? [];

  return (
    <Card className="border border-border/60 shadow-sm">
      <CardHeader className="p-5">
        <div className="flex items-start justify-between gap-4">
          <div>
            <CardTitle className="text-base font-semibold flex items-center gap-2">
              <GraduationCap className="w-4 h-4" />
              Program Studi
            </CardTitle>
            <CardDescription className="text-xs">
              Data dari GET /api/prodis
            </CardDescription>
          </div>
          <AddProdiDialog />
        </div>
      </CardHeader>
      <CardContent className="p-5 pt-0 text-xs">
        {prodisQuery.isLoading && (
          <div className="space-y-2">
            {[1, 2, 3].map((i) => (
              <Skeleton key={i} className="h-12 w-full rounded-lg" />
            ))}
          </div>
        )}

        {prodisQuery.isError && (
          <p className="text-rose-600">
            Gagal memuat daftar program studi dari server.
          </p>
        )}

        {!prodisQuery.isLoading &&
          !prodisQuery.isError &&
          prodis.length === 0 && (
            <p className="text-muted-foreground">
              Belum ada program studi aktif.
            </p>
          )}

        <div className="space-y-2">
          {prodis.map((prodi) => (
            <div
              key={prodi.id}
              className="flex items-center justify-between gap-4 p-3 rounded-lg border"
            >
              <div>
                <p className="font-semibold text-foreground">{prodi.name}</p>
                <p className="text-muted-foreground font-mono text-[11px]">
                  {prodi.code}
                </p>
              </div>
              <Badge variant="secondary">{prodi.degree}</Badge>
            </div>
          ))}
        </div>
      </CardContent>
    </Card>
  );
}

function AddProdiDialog() {
  const [open, setOpen] = useState(false);
  const [code, setCode] = useState("");
  const [name, setName] = useState("");
  const [degree, setDegree] = useState("S1");

  const { mutateAsync, isPending } = useCreateProdi();

  const resetForm = () => {
    setCode("");
    setName("");
    setDegree("S1");
  };

  const handleSubmit = async (event: React.FormEvent) => {
    event.preventDefault();

    await mutateAsync(
      { code: code.trim(), name: name.trim(), degree },
      {
        onSuccess: (prodi) => {
          toast.success(`${prodi.name} berhasil ditambahkan.`);
          resetForm();
          setOpen(false);
        },
        onError: (err) => {
          if (isAxiosError(err) && err.response?.status === 422) {
            const errors = err.response.data?.errors as
              | Record<string, string[]>
              | undefined;
            const firstError = errors ? Object.values(errors)[0]?.[0] : null;

            toast.error("Data program studi tidak valid", {
              description:
                firstError ?? err.response.data?.message ?? "Periksa isian form.",
            });
            return;
          }

          toast.error("Gagal menambah program studi", {
            description: "Coba lagi beberapa saat.",
          });
        },
      },
    );
  };

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        setOpen(next);
        if (!next) resetForm();
      }}
    >
      <DialogTrigger render={<Button size="sm" className="gap-1.5" />}>
        <Plus className="w-4 h-4" />
        Tambah Prodi
      </DialogTrigger>

      <DialogContent>
        <DialogHeader>
          <DialogTitle>Tambah Program Studi</DialogTitle>
          <DialogDescription>
            Data program studi baru disimpan ke master data.
          </DialogDescription>
        </DialogHeader>

        <form onSubmit={handleSubmit} className="space-y-3">
          <Field>
            <FieldLabel htmlFor="prodi-code">
              Kode <span className="text-red-500">*</span>
            </FieldLabel>
            <Input
              id="prodi-code"
              value={code}
              onChange={(event) => setCode(event.target.value.toUpperCase())}
              placeholder="Contoh: TS"
              maxLength={20}
              required
            />
          </Field>

          <Field>
            <FieldLabel htmlFor="prodi-name">
              Nama Program Studi <span className="text-red-500">*</span>
            </FieldLabel>
            <Input
              id="prodi-name"
              value={name}
              onChange={(event) => setName(event.target.value)}
              placeholder="Contoh: Teknik Sipil"
              maxLength={100}
              required
            />
          </Field>

          <Field>
            <FieldLabel>Jenjang <span className="text-red-500">*</span></FieldLabel>
            <Select
              value={degree}
              onValueChange={(value) => setDegree(value ?? "S1")}
            >
              <SelectTrigger className="w-full">
                <SelectValue placeholder="Pilih jenjang" />
              </SelectTrigger>
              <SelectContent>
                {DEGREE_OPTIONS.map((option) => (
                  <SelectItem key={option} value={option}>
                    {option}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </Field>

          <DialogFooter>
            <Button
              type="button"
              variant="outline"
              onClick={() => setOpen(false)}
              disabled={isPending}
            >
              Batal
            </Button>
            <Button type="submit" disabled={isPending}>
              {isPending && <Loader2 className="w-4 h-4 animate-spin" />}
              Simpan
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
