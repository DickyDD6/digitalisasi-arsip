"use client";

import { Download } from "lucide-react";
import { Button } from "@repo/ui/button";
import { auditLogService } from "../services/audit-log.service";

export function ExportLogButton() {
  return (
    <Button
      variant="outline"
      onClick={() =>
        window.open(
          auditLogService.exportUrl(),
          "_blank",
          "noopener,noreferrer",
        )
      }
    >
      <Download className="w-4 h-4 mr-1.5" />
      Export Log
    </Button>
  );
}
