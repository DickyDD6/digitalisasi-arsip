"use client";

import React, { useMemo, useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import {
  Bell,
  CheckCircle2,
  AlertCircle,
  Info,
  AlertTriangle,
  CheckCheck,
  Check,
  Trash2,
  ExternalLink,
  Loader2,
  ChevronLeft,
  ChevronRight,
} from "lucide-react";
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@repo/ui/card";
import { Button } from "@repo/ui/button";
import { Input } from "@repo/ui/input";
import { Badge } from "@repo/ui/badge";
import { toast } from "sonner";
import { notificationQueries } from "@/features/notifications/queries/notifications.queries";
import {
  notificationsService,
  type NotificationItem,
  type NotificationType,
} from "@/features/notifications/services/notifications.service";
import { formatRelativeTime } from "@/features/notifications/lib/relative-time";

const PER_PAGE = 10;

const TYPE_FILTERS: Array<{ value: "all" | NotificationType; label: string }> = [
  { value: "all", label: "Semua" },
  { value: "info", label: "Info" },
  { value: "success", label: "Sukses" },
  { value: "warning", label: "Peringatan" },
  { value: "danger", label: "Bahaya" },
];

const typeIcon = (type: NotificationType) => {
  if (type === "danger") {
    return <AlertTriangle className="w-5 h-5 text-rose-500 shrink-0 mt-0.5" />;
  }

  if (type === "warning") {
    return <AlertCircle className="w-5 h-5 text-amber-500 shrink-0 mt-0.5" />;
  }

  if (type === "success") {
    return (
      <CheckCircle2 className="w-5 h-5 text-emerald-500 shrink-0 mt-0.5" />
    );
  }

  return <Info className="w-5 h-5 text-blue-500 shrink-0 mt-0.5" />;
};

const typeBadge = (type: NotificationType) => {
  if (type === "danger") {
    return "bg-rose-100 text-rose-700 border-rose-200";
  }

  if (type === "warning") {
    return "bg-amber-100 text-amber-700 border-amber-200";
  }

  if (type === "success") {
    return "bg-emerald-100 text-emerald-700 border-emerald-200";
  }

  return "bg-blue-100 text-blue-700 border-blue-200";
};

const typeLabel = (type: NotificationType) => {
  if (type === "danger") return "Bahaya";
  if (type === "warning") return "Peringatan";
  if (type === "success") return "Sukses";
  return "Info";
};

export default function NotificationsPage() {
  const queryClient = useQueryClient();

  const [page, setPage] = useState(1);
  const [activeTab, setActiveTab] = useState<"all" | "unread">("all");
  const [activeType, setActiveType] = useState<"all" | NotificationType>("all");
  const [searchQuery, setSearchQuery] = useState("");

  const listQuery = useQuery(
    notificationQueries.list(page, PER_PAGE, activeTab === "unread"),
  );

  const notifications = useMemo(
    () => listQuery.data?.data ?? [],
    [listQuery.data],
  );
  const meta = listQuery.data?.meta;
  const unreadCount = meta?.unread_count ?? 0;

  const invalidateNotifications = () => {
    queryClient.invalidateQueries({ queryKey: notificationQueries.all });
  };

  const markAsRead = useMutation({
    mutationFn: (id: string) => notificationsService.markAsRead(id),
    onSuccess: invalidateNotifications,
    onError: () => toast.error("Gagal menandai notifikasi sebagai dibaca."),
  });

  const markAllAsRead = useMutation({
    mutationFn: () => notificationsService.markAllAsRead(),
    onSuccess: () => {
      invalidateNotifications();
      toast.success("Semua notifikasi ditandai telah dibaca.");
    },
    onError: () => toast.error("Gagal menandai semua notifikasi."),
  });

  const deleteNotification = useMutation({
    mutationFn: (id: string) => notificationsService.deleteNotification(id),
    onSuccess: () => {
      invalidateNotifications();
      toast.success("Notifikasi dihapus.");
    },
    onError: () => toast.error("Gagal menghapus notifikasi."),
  });

  const filteredNotifications = useMemo(() => {
    return notifications.filter((item: NotificationItem) => {
      if (activeType !== "all" && item.type !== activeType) return false;

      if (searchQuery.trim()) {
        const q = searchQuery.toLowerCase();
        const matchesTitle = item.title.toLowerCase().includes(q);
        const matchesMessage = item.message.toLowerCase().includes(q);
        if (!matchesTitle && !matchesMessage) return false;
      }

      return true;
    });
  }, [notifications, activeType, searchQuery]);

  const warningCount = notifications.filter(
    (item) => item.type === "warning" || item.type === "danger",
  ).length;

  const latestNotification = notifications[0];

  const handleTabChange = (tab: "all" | "unread") => {
    setActiveTab(tab);
    setPage(1);
  };

  return (
    <div className="flex flex-col gap-6 w-full pb-10">
      <Card className="border border-border/60 bg-card/90 shadow-sm backdrop-blur">
        <CardHeader className="p-5 sm:p-6">
          <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
              <CardTitle className="text-xl sm:text-2xl font-bold tracking-tight text-foreground">
                Notifikasi
              </CardTitle>
              <CardDescription className="text-sm text-muted-foreground mt-1">
                Peringatan sistem dan aktivitas terbaru untuk akun Anda
              </CardDescription>
            </div>
            <Button
              onClick={() => markAllAsRead.mutate()}
              disabled={markAllAsRead.isPending || unreadCount === 0}
              className="bg-[#F54A00] hover:bg-[#d64100] text-white shadow-sm font-medium gap-2 self-start md:self-auto"
            >
              {markAllAsRead.isPending ? (
                <Loader2 className="w-4 h-4 animate-spin" />
              ) : (
                <CheckCheck className="w-4 h-4" />
              )}
              Tandai Semua Telah Dibaca
            </Button>
          </div>
        </CardHeader>
      </Card>

      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <Card className="border border-border/60 bg-card shadow-sm p-4 sm:p-5">
          <div className="flex items-center justify-between">
            <div className="space-y-1">
              <p className="text-xs text-muted-foreground font-normal">
                Total Notifikasi
              </p>
              <p className="text-2xl font-semibold tracking-tight text-[#155DFC]">
                {meta?.total ?? 0}
              </p>
            </div>
            <div className="w-10 h-10 rounded-xl bg-[#DBEAFE] text-[#155DFC] dark:bg-blue-950 dark:text-blue-300 flex items-center justify-center shrink-0">
              <Bell className="w-5 h-5" />
            </div>
          </div>
        </Card>

        <Card className="border border-border/60 bg-card shadow-sm p-4 sm:p-5">
          <div className="flex items-center justify-between">
            <div className="space-y-1">
              <p className="text-xs text-muted-foreground font-normal">
                Belum Dibaca
              </p>
              <p className="text-2xl font-semibold tracking-tight text-[#F54A00]">
                {unreadCount}
              </p>
            </div>
            <div className="w-10 h-10 rounded-xl bg-[#FFEDD4] text-[#F54A00] dark:bg-orange-950 dark:text-orange-300 flex items-center justify-center shrink-0">
              <Info className="w-5 h-5" />
            </div>
          </div>
        </Card>

        <Card className="border border-border/60 bg-card shadow-sm p-4 sm:p-5">
          <div className="flex items-center justify-between">
            <div className="space-y-1">
              <p className="text-xs text-muted-foreground font-normal">
                Perlu Perhatian
              </p>
              <p className="text-2xl font-semibold tracking-tight text-[#E7000B]">
                {warningCount}
              </p>
              <p className="text-[10px] text-muted-foreground">
                {latestNotification
                  ? `Terakhir: ${formatRelativeTime(latestNotification.created_at)}`
                  : "Belum ada notifikasi"}
              </p>
            </div>
            <div className="w-10 h-10 rounded-xl bg-[#FFE2E2] text-[#E7000B] dark:bg-rose-950 dark:text-rose-300 flex items-center justify-center shrink-0">
              <AlertCircle className="w-5 h-5" />
            </div>
          </div>
        </Card>
      </div>

      <div className="space-y-3">
        <div className="relative">
          <Input
            placeholder="Cari notifikasi di halaman ini..."
            value={searchQuery}
            onChange={(e) => setSearchQuery(e.target.value)}
            className="h-10 text-xs rounded-xl border-border/60"
          />
        </div>

        <div className="flex flex-wrap items-center gap-2">
          {TYPE_FILTERS.map((filter) => (
            <Button
              key={filter.value}
              variant={activeType === filter.value ? "default" : "outline"}
              size="sm"
              onClick={() => setActiveType(filter.value)}
              className={
                activeType === filter.value
                  ? "h-8 text-xs rounded-xl bg-[#F54A00] text-white font-medium"
                  : "h-8 text-xs rounded-xl bg-card border-border/60 font-normal text-muted-foreground hover:text-foreground"
              }
            >
              {filter.label}
            </Button>
          ))}
        </div>
      </div>

      <Card className="border border-border/60 bg-card shadow-sm overflow-hidden">
        <div className="grid grid-cols-2 border-b border-border/60 bg-muted/40">
          <button
            onClick={() => handleTabChange("all")}
            className={`py-3.5 text-xs font-semibold text-center transition-colors border-b-2 ${
              activeTab === "all"
                ? "border-[#F54A00] text-[#F54A00] bg-card"
                : "border-transparent text-muted-foreground hover:text-foreground"
            }`}
          >
            Semua ({meta?.total ?? 0})
          </button>
          <button
            onClick={() => handleTabChange("unread")}
            className={`py-3.5 text-xs font-semibold text-center transition-colors border-b-2 ${
              activeTab === "unread"
                ? "border-[#F54A00] text-[#F54A00] bg-card"
                : "border-transparent text-muted-foreground hover:text-foreground"
            }`}
          >
            Belum Dibaca ({unreadCount})
          </button>
        </div>

        <CardContent className="p-0 divide-y divide-border/60">
          {listQuery.isLoading ? (
            <div className="p-10 flex items-center justify-center gap-2 text-xs text-muted-foreground">
              <Loader2 className="w-4 h-4 animate-spin" />
              Memuat notifikasi...
            </div>
          ) : listQuery.isError ? (
            <div className="p-10 text-center text-xs text-rose-600">
              Gagal memuat notifikasi. Coba muat ulang halaman.
            </div>
          ) : filteredNotifications.length > 0 ? (
            filteredNotifications.map((item) => {
              const isRead = item.read_at !== null;

              return (
                <div
                  key={item.id}
                  className={`p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4 transition-colors ${
                    isRead ? "bg-card opacity-75" : "bg-muted/30"
                  }`}
                >
                  <div className="flex items-start gap-3.5">
                    {typeIcon(item.type)}

                    <div className="space-y-1">
                      <div className="flex items-center gap-2 flex-wrap">
                        <h4 className="text-sm font-semibold text-foreground">
                          {item.title}
                        </h4>
                        {!isRead && (
                          <span className="w-2 h-2 rounded-full bg-rose-600 inline-block" />
                        )}
                      </div>
                      <p className="text-xs text-muted-foreground leading-relaxed">
                        {item.message}
                      </p>
                      <div className="flex items-center gap-2 text-[11px] text-muted-foreground pt-1 flex-wrap">
                        <span>{formatRelativeTime(item.created_at)}</span>
                        {!isRead && (
                          <>
                            <span>•</span>
                            <Button
                              variant="link"
                              size="sm"
                              disabled={markAsRead.isPending}
                              onClick={() => markAsRead.mutate(item.id)}
                              className="h-auto p-0 text-[11px] text-[#F54A00] font-medium"
                            >
                              <Check className="w-3 h-3 mr-1" />
                              Tandai Sudah Dibaca
                            </Button>
                          </>
                        )}
                        {item.action_url && (
                          <>
                            <span>•</span>
                            <Button
                              variant="link"
                              size="sm"
                              onClick={() => {
                                if (!isRead) markAsRead.mutate(item.id);
                                window.location.assign(item.action_url as string);
                              }}
                              className="h-auto p-0 text-[11px] text-[#155DFC] font-medium"
                            >
                              <ExternalLink className="w-3 h-3 mr-1" />
                              Buka
                            </Button>
                          </>
                        )}
                        <span>•</span>
                        <Button
                          variant="link"
                          size="sm"
                          disabled={deleteNotification.isPending}
                          onClick={() => deleteNotification.mutate(item.id)}
                          className="h-auto p-0 text-[11px] text-rose-600 font-medium"
                        >
                          <Trash2 className="w-3 h-3 mr-1" />
                          Hapus
                        </Button>
                      </div>
                    </div>
                  </div>

                  <div className="flex items-center gap-2 self-end sm:self-center">
                    <Badge
                      variant="secondary"
                      className={`text-[11px] ${typeBadge(item.type)}`}
                    >
                      {typeLabel(item.type)}
                    </Badge>
                  </div>
                </div>
              );
            })
          ) : (
            <div className="p-12 text-center text-xs text-muted-foreground space-y-1">
              <p className="font-medium text-foreground">
                Tidak ada notifikasi
              </p>
              <p>Tidak ada notifikasi yang sesuai dengan filter saat ini.</p>
            </div>
          )}
        </CardContent>

        {meta && meta.last_page > 1 && (
          <div className="flex items-center justify-between gap-2 border-t border-border/60 p-3">
            <Button
              variant="outline"
              size="sm"
              disabled={page <= 1}
              onClick={() => setPage((current) => Math.max(1, current - 1))}
              className="h-8 text-xs gap-1"
            >
              <ChevronLeft className="w-4 h-4" />
              Sebelumnya
            </Button>
            <span className="text-[11px] text-muted-foreground">
              Halaman {meta.current_page} dari {meta.last_page}
            </span>
            <Button
              variant="outline"
              size="sm"
              disabled={page >= meta.last_page}
              onClick={() =>
                setPage((current) => Math.min(meta.last_page, current + 1))
              }
              className="h-8 text-xs gap-1"
            >
              Berikutnya
              <ChevronRight className="w-4 h-4" />
            </Button>
          </div>
        )}
      </Card>
    </div>
  );
}
