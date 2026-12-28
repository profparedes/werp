import { keepPreviousData, useQuery } from "@tanstack/react-query";
import type { ModuleKey } from "@werp/shared-types";

import { api } from "@/lib/api";
import { queryKeys } from "@/lib/query-client";
import type { TimelineBucket, TimelineResponse } from "@/lib/timeline";

export type {
  TimelineBucket,
  TimelineBucketCounts,
  TimelineItem,
  TimelineResponse,
  TimelineSummary,
} from "@/lib/timeline";

export interface TimelineFilters {
  module?: ModuleKey | null;
  bucket?: TimelineBucket | null;
}

interface TimelineApiResponse {
  data: TimelineResponse;
}

/**
 * Deadlines timeline for the authenticated tenant (`GET /api/timeline`).
 *
 * Filters are sent as optional query params (`module`, `bucket`) and included
 * in the cache key; the previous result stays visible while the next filter
 * loads. The short `staleTime` and `refetchOnMount: "always"` keep the page
 * fresh when navigating back after editing module records.
 */
export function useTimeline(filters: TimelineFilters = {}) {
  const module = filters.module ?? null;
  const bucket = filters.bucket ?? null;

  return useQuery({
    queryKey: queryKeys.timeline.list({ module, bucket }),
    queryFn: async (): Promise<TimelineResponse> => {
      const response = await api.get<TimelineApiResponse>("/timeline", {
        query: { module, bucket },
      });
      return response.data;
    },
    placeholderData: keepPreviousData,
    staleTime: 10_000,
    refetchOnMount: "always",
  });
}
