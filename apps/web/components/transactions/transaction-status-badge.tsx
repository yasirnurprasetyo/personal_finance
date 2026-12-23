import { Badge } from "@/components/ui/badge";
import type { JournalStatus, TransactionStatus } from "@/types/transaction";

interface TransactionStatusBadgeProps {
  status: TransactionStatus | JournalStatus;
  isReversed?: boolean;
}

export function TransactionStatusBadge({
  status,
  isReversed = false,
}: TransactionStatusBadgeProps) {
  return (
    <div className="inline-flex flex-wrap items-center gap-1.5">
      <Badge variant={status === "POSTED" ? "success" : "warning"}>
        {status === "POSTED" ? "Diposting" : "Draft"}
      </Badge>
      {isReversed ? <Badge variant="destructive">Dibalikkan</Badge> : null}
    </div>
  );
}
