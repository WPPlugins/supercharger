import { createApi } from '@reduxjs/toolkit/query/react';
import { createBaseQuery } from './common';
import { configApi } from './config';

export interface IndexStats {
  total_indexed: number;
  total_indexable: number;
  total_excluded: number;
  total_skipped: number;
  unindexed: number;
  skip_reasons: Record<string, number>;
  last_updated: string;
}

export interface ActivityItem {
  message: string;
  status: 'success' | 'error' | 'warning' | 'info';
  timestamp: string;
  time_ago: string;
}

export interface NextPost {
  has_more: boolean;
  post_id: number | null;
  post_title?: string;
  post_type?: string;
}

export interface CronStatus {
  active: boolean;
  next_run: string | null;
  next_run_ts: number | null;
  time_until: string | null;
}

export const indexingApi = createApi({
  reducerPath: 'indexingApi',
  baseQuery: createBaseQuery(),
  tagTypes: ['Index', 'Activity'],
  endpoints: builder => ({
    getIndexStats: builder.query<IndexStats, void>({
      query: () => 'index/stats',
      providesTags: ['Index'],
      transformResponse: (resp: any): IndexStats => {
        return resp?.data || {
          total_indexed: 0,
          total_indexable: 0,
          total_excluded: 0,
          total_skipped: 0,
          unindexed: 0,
          skip_reasons: {},
          last_updated: ''
        };
      },
    }),

    getNextPost: builder.query<NextPost, { type: 'full' | 'incremental'; offset?: number }>({
      query: ({ type, offset }) => ({
        url: 'index/next-post',
        params: offset !== undefined ? { type, offset } : { type },
      }),
      providesTags: ['Index'],
      transformResponse: (resp: any): NextPost => {
        return (
          resp?.data || {
            has_more: false,
            post_id: null,
          }
        );
      },
    }),

    indexPost: builder.mutation<
      {
        success: boolean;
        message?: string;
        data?: {
          status: 'success' | 'skipped' | 'error';
          post_id: number;
          reason?: string;
          message?: string;
        };
      },
      { postId: number; force?: boolean }
    >({
      query: ({ postId, force = false }) => ({
        url: `index/post/${postId}`,
        method: 'POST',
        body: { force },
      }),
      invalidatesTags: ['Index', 'Activity'],
      async onQueryStarted(_, { dispatch }) {
        dispatch(configApi.util.invalidateTags(['Config']));
      },
    }),

    clearData: builder.mutation<{ success: boolean; message?: string; data?: { vectors_cleared: number } }, void>({
      query: () => ({
        url: 'index/clear',
        method: 'POST',
      }),
      invalidatesTags: ['Index', 'Activity'],
      async onQueryStarted(_, { dispatch }) {
        dispatch(configApi.util.invalidateTags(['Config']));
      },
    }),

    clearSkipped: builder.mutation<{ success: boolean; message?: string; data?: { skipped_cleared: number } }, void>({
      query: () => ({
        url: 'index/clear-skipped',
        method: 'POST',
      }),
      invalidatesTags: ['Index', 'Activity'],
    }),

    getRecentActivity: builder.query<ActivityItem[], void>({
      query: () => 'index/activity',
      providesTags: ['Activity'],
      transformResponse: (resp: any): ActivityItem[] => {
        return Array.isArray(resp?.data) ? resp.data : [];
      },
    }),

    clearActivity: builder.mutation<{ success: boolean; message?: string }, void>({
      query: () => ({
        url: 'index/activity',
        method: 'DELETE',
      }),
      invalidatesTags: ['Activity'],
    }),

    removePost: builder.mutation<{ success: boolean; message?: string }, number>({
      query: postId => ({
        url: `index/post/${postId}`,
        method: 'DELETE',
      }),
      invalidatesTags: ['Index', 'Activity'],
    }),

    getCronStatus: builder.query<CronStatus, void>({
      query: () => 'index/cron-status',
      providesTags: ['Index'],
      transformResponse: (resp: any): CronStatus => {
        return (
          resp?.data || {
            active: false,
            next_run: null,
            next_run_ts: null,
            time_until: null,
          }
        );
      },
    }),
  }),
});

export const {
  useGetIndexStatsQuery,
  useGetNextPostQuery,
  useIndexPostMutation,
  useClearDataMutation,
  useClearSkippedMutation,
  useGetRecentActivityQuery: useGetIndexingActivityQuery,
  useClearActivityMutation: useClearIndexingActivityMutation,
  useRemovePostMutation,
  useGetCronStatusQuery: useGetIndexingCronStatusQuery,
} = indexingApi;
