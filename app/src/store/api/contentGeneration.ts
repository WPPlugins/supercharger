import { createApi } from '@reduxjs/toolkit/query/react';
import { createBaseQuery } from './common';
import { configApi } from './config';

export interface GenerationStats {
  total_posts: number;
  generated_posts: number;
  pending_posts: number;
  skipped_posts: number;
  excluded_posts: number;
  total_modules: number;
  total_tasks: number;
  skip_reasons: Record<string, number>;
  modules: {
    [moduleSlug: string]: {
      title: string;
      tasks: {
        [taskId: string]: {
          title: string;
          description: string;
          generated_count: number;
        };
      };
    };
  };
}

export interface GenerationNextPost {
  has_more: boolean;
  post_id: number | null;
  post_title?: string;
  post_type?: string;
}

export interface GenerationActivityItem {
  message: string;
  status: 'success' | 'error' | 'warning' | 'info';
  timestamp: string;
  time_ago: string;
  data?: Record<string, any>;
}

export interface PostGenerationResponse {
  success: boolean;
  generated: boolean;
  post_id: number;
  skipped?: boolean;
  tasks?: Record<string, any>;
  error?: string;
  message?: string;
}

export interface ClearContentResponse {
  success: boolean;
  cleared_count: number;
  error?: string;
  message?: string;
}

export interface GenerationCronStatus {
  active: boolean;
  next_run: string | null;
  next_run_ts: number | null;
  time_until: string | null;
}

export const contentGenerationApi = createApi({
  reducerPath: 'contentGenerationApi',
  baseQuery: createBaseQuery(),
  tagTypes: ['Generation', 'Activity'],
  endpoints: builder => ({
    getGenerationStats: builder.query<GenerationStats, void>({
      query: () => 'content-generation/stats',
      providesTags: ['Generation'],
      transformResponse: (resp: any): GenerationStats => {
        return (
          resp?.data || {
            total_posts: 0,
            generated_posts: 0,
            pending_posts: 0,
            skipped_posts: 0,
            excluded_posts: 0,
            total_modules: 0,
            total_tasks: 0,
            skip_reasons: {},
            modules: {},
          }
        );
      },
    }),

    getNextPost: builder.query<
      GenerationNextPost,
      { type: 'full' | 'incremental'; offset?: number; module_slug?: string }
    >({
      query: ({ type, offset, module_slug }) => ({
        url: 'content-generation/next-post',
        params: { type, offset, module_slug },
      }),
      providesTags: ['Generation'],
      transformResponse: (resp: any): GenerationNextPost => {
        return (
          resp?.data || {
            has_more: false,
            post_id: null,
          }
        );
      },
    }),

    generateForPost: builder.mutation<
      PostGenerationResponse,
      { id: number; force?: boolean; module_slug?: string; task_id?: string }
    >({
      query: ({ id, force = false, module_slug, task_id }) => ({
        url: `content-generation/post/${id}`,
        method: 'POST',
        body: { force, module_slug, task_id },
      }),
      invalidatesTags: ['Generation', 'Activity'],
      transformResponse: (resp: any): PostGenerationResponse => {
        // Return full response with success field
        if (resp?.data) {
          return {
            success: resp.success !== false,
            ...resp.data,
          };
        }
        return resp;
      },
      async onQueryStarted(_, { dispatch }) {
        dispatch(configApi.util.invalidateTags(['Config']));
      },
    }),

    clearContent: builder.mutation<ClearContentResponse, { module_slug?: string; task_id?: string; confirm: boolean }>({
      query: params => ({
        url: 'content-generation/clear',
        method: 'POST',
        body: params,
      }),
      invalidatesTags: ['Generation', 'Activity'],
      transformResponse: (resp: any): ClearContentResponse => {
        return resp?.data || resp;
      },
      async onQueryStarted(_, { dispatch }) {
        dispatch(configApi.util.invalidateTags(['Config']));
      },
    }),

    clearSkipped: builder.mutation<{ success: boolean; message?: string; data?: { skipped_cleared: number } }, void>({
      query: () => ({
        url: 'content-generation/clear-skipped',
        method: 'POST',
      }),
      invalidatesTags: ['Generation', 'Activity'],
    }),

    getRecentActivity: builder.query<GenerationActivityItem[], void>({
      query: () => 'content-generation/activity',
      providesTags: ['Activity'],
      transformResponse: (resp: any): GenerationActivityItem[] => {
        return Array.isArray(resp?.data) ? resp.data : [];
      },
    }),

    clearActivity: builder.mutation<{ success: boolean; message?: string }, void>({
      query: () => ({
        url: 'content-generation/activity',
        method: 'DELETE',
      }),
      invalidatesTags: ['Activity'],
    }),

    getCronStatus: builder.query<GenerationCronStatus, void>({
      query: () => 'content-generation/cron-status',
      providesTags: ['Generation'],
      transformResponse: (resp: any): GenerationCronStatus => {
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
  useGetGenerationStatsQuery,
  useGenerateForPostMutation,
  useClearContentMutation,
  useClearSkippedMutation: useClearGenerationSkippedMutation,
  useGetRecentActivityQuery: useGetGenerationActivityQuery,
  useClearActivityMutation: useClearGenerationActivityMutation,
  useGetCronStatusQuery: useGetGenerationCronStatusQuery,
} = contentGenerationApi;
