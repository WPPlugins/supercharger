import { createApi } from '@reduxjs/toolkit/query/react';
import { createBaseQuery } from './common';

export interface CacheGroup {
  slug: string;
  name: string;
  entries: number;
  size: number;
}

export interface CleanupStatsResponse {
  success: boolean;
  cache: {
    total_entries: number;
    active_entries: number;
    expired_entries: number;
    total_size: number;
    groups: CacheGroup[];
  };
  statistics: {
    count: number;
    size: number;
    oldest: string | null;
  };
  logs: {
    count: number;
    size: number;
    oldest: string | null;
  };
  next_cleanup: {
    daily: number | null;
    weekly: number | null;
  };
}

export interface ClearResponse {
  success: boolean;
  deleted: number;
  message: string;
}

export const cleanupApi = createApi({
  reducerPath: 'cleanupApi',
  baseQuery: createBaseQuery(),
  tagTypes: ['CleanupStats'],
  endpoints: builder => ({
    getCleanupStats: builder.query<CleanupStatsResponse, void>({
      query: () => 'cleanup/stats',
      providesTags: ['CleanupStats'],
    }),
    clearCache: builder.mutation<ClearResponse, { group?: string }>({
      query: ({ group }) => ({
        url: 'cleanup/cache/clear',
        method: 'POST',
        body: { group },
      }),
      invalidatesTags: ['CleanupStats'],
    }),
    clearStatistics: builder.mutation<ClearResponse, void>({
      query: () => ({
        url: 'cleanup/statistics/clear',
        method: 'POST',
      }),
      invalidatesTags: ['CleanupStats'],
    }),
    clearLogs: builder.mutation<ClearResponse, void>({
      query: () => ({
        url: 'cleanup/logs/clear',
        method: 'POST',
      }),
      invalidatesTags: ['CleanupStats'],
    }),
  }),
});

export const {
  useGetCleanupStatsQuery,
  useClearCacheMutation,
  useClearStatisticsMutation,
  useClearLogsMutation,
} = cleanupApi;
