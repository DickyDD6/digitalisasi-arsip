import { queryOptions } from "@tanstack/react-query";
import { backupsService } from "../services/backups.service";

export const backupQueries = {
  all: ["backups"] as const,
  list: (page = 1) =>
    queryOptions({
      queryKey: [...backupQueries.all, "list", page],
      queryFn: () => backupsService.getBackups(page),
      staleTime: 1000 * 30,
    }),
};
