import { createApi } from '@reduxjs/toolkit/query/react';
import { createBaseQuery, buildWpRestUrl } from './common';

export interface LogEntry {
  id: number;
  timestamp: string;
  level: 'success' | 'info' | 'notice' | 'warning' | 'error' | 'system' | 'debug';
  component: string;
  module?: string;
  operation?: string;
  message: string;
  context?: any;
  user_id?: number;
  ip_address?: string;
  request_id?: string;
}

export interface LogsResponse {
  logs: LogEntry[];
  total_count: number;
  page: number;
  per_page: number;
}

export interface LogMetadata {
  components: string[];
  modules: string[];
  levels: string[];
}

export interface LogFilters {
  page: number;
  per_page: number;
  order_by: string;
  order: 'ASC' | 'DESC';
  levels: string[];
  component: string;
  module: string;
  search: string;
}

export const logsApi = createApi({
  reducerPath: 'logsApi',
  baseQuery: createBaseQuery(),
  tagTypes: ['Logs', 'LogsMetadata'],
  endpoints: builder => ({
    getLogs: builder.query<LogsResponse, LogFilters>({
      query: filters => {
        const params: Record<string, any> = {};

        Object.entries(filters).forEach(([key, value]) => {
          if (key === 'levels' && Array.isArray(value) && value.length > 0) {
            // Send levels as comma-separated string
            params.level = value.join(',');
          } else if (value && value !== '' && value !== 'all' && key !== 'levels') {
            params[key] = value;
          }
        });

        return {
          url: buildWpRestUrl('logs', params),
          credentials: 'include' as const,
        };
      },
      keepUnusedDataFor: 0,
      providesTags: ['Logs'],
      transformResponse: (resp: any): LogsResponse => {
        return resp?.data || resp || { logs: [], total_count: 0, page: 1, per_page: 50 };
      },
    }),
    getLogsMetadata: builder.query<LogMetadata, void>({
      query: () => ({
        url: buildWpRestUrl('logs/metadata'),
        credentials: 'include' as const,
      }),
      keepUnusedDataFor: 0,
      providesTags: ['LogsMetadata'],
      transformResponse: (resp: any): LogMetadata => {
        return resp?.data || resp || { components: [], modules: [], levels: [] };
      },
    }),
    clearAllLogs: builder.mutation<{ success: boolean }, void>({
      query: () => ({
        url: buildWpRestUrl('logs/clear-all'),
        method: 'DELETE',
        credentials: 'include' as const,
      }),
      invalidatesTags: ['Logs', 'LogsMetadata'],
      transformResponse: (resp: any) => {
        return resp || { success: true };
      },
    }),
    exportLogs: builder.mutation<string, { format?: 'csv' | 'json' }>({
      query: ({ format = 'csv' }) => {
        return {
          url: buildWpRestUrl('logs/export', { format }),
          method: 'GET',
          credentials: 'include' as const,
          responseHandler: 'text',
        };
      },
      transformResponse: (response: string) => {
        return response;
      },
    }),
  }),
});

export const { useGetLogsQuery, useGetLogsMetadataQuery, useClearAllLogsMutation, useExportLogsMutation } = logsApi;
