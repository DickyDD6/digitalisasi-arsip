import {
  PageActions,
  PageDescription,
  PageHeader,
  PageTitle,
} from "@/shared/components/page-header";
import { LogActivityContent } from "@/features/log-activity/components/log-activity-content";
import { ExportLogButton } from "@/features/log-activity/components/export-log-button";

export default function LogActivityPage() {
  return (
    <>
      <PageHeader>
        <PageTitle>Log Aktivitas</PageTitle>
        <PageDescription>
          Monitoring dan audit trail seluruh aktivitas pengguna
        </PageDescription>
        <PageActions>
          <ExportLogButton />
        </PageActions>
      </PageHeader>

      <LogActivityContent />
    </>
  );
}
