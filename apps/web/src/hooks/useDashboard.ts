import { useQuery } from "@tanstack/react-query";
import type { ModuleKey } from "@werp/shared-types";

import { api } from "@/lib/api";
import { queryKeys } from "@/lib/query-client";

export interface RqsExpirationItem {
  id: string;
  code: string;
  welder_name: string | null;
  expiration_date: string;
  days_remaining: number;
  status: string | null;
}

export interface InspectorExpirationItem {
  id: string;
  name: string;
  registration_code: string | null;
  certification_level: string | null;
  expiration_date: string;
  days_remaining: number;
  status: string | null;
}

export interface EquipmentExpirationItem {
  id: string;
  name: string;
  serial_number: string;
  calibration_expiration_date: string;
  days_remaining: number;
  status: string | null;
}

export interface DashboardExpirationBucket<TItem> {
  expiring_soon: number;
  expired: number;
  expiring_soon_items: TItem[];
  expired_items: TItem[];
}

export interface DashboardSummary {
  generated_at: string;
  window_days: number;
  counts: Record<ModuleKey, number>;
  expirations: {
    rqs: DashboardExpirationBucket<RqsExpirationItem>;
    inspectors: DashboardExpirationBucket<InspectorExpirationItem>;
    equipments: DashboardExpirationBucket<EquipmentExpirationItem>;
  };
  joints_by_status: Record<string, number>;
  inspections_by_result: Record<string, number>;
}

interface DashboardSummaryResponse {
  data: DashboardSummary;
}

/**
 * Aggregated metrics for the authenticated tenant (`GET /api/dashboard/summary`).
 *
 * Counts, RQS/certificate/calibration expirations, and joint/inspection totals
 * always come from the API (nothing hardcoded in the front-end).
 */
export function useDashboardSummary() {
  return useQuery({
    queryKey: queryKeys.dashboard.indicators(),
    queryFn: async (): Promise<DashboardSummary> => {
      const response = await api.get<DashboardSummaryResponse>("/dashboard/summary");
      return response.data;
    },
  });
}
