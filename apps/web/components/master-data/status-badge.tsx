import { Badge } from "@/components/ui/badge";

interface StatusBadgeProps {
  isActive: boolean;
  activeLabel?: string;
  inactiveLabel?: string;
}

export function StatusBadge({
  isActive,
  activeLabel = "Aktif",
  inactiveLabel = "Nonaktif",
}: StatusBadgeProps) {
  return (
    <Badge variant={isActive ? "success" : "secondary"}>
      {isActive ? activeLabel : inactiveLabel}
    </Badge>
  );
}
