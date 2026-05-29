import { createApi } from '@reduxjs/toolkit/query/react';
import { createBaseQuery } from './common';
import { configApi } from './config';
import { indexingApi } from './indexing';
import { contentGenerationApi } from './contentGeneration';
import { aiStatsApi } from './aiStats';

export interface SettingsData {
  fields: Record<
    string,
    {
      title: string;
      description?: string;
      fields: Record<string, any>;
    }
  >;
  values: Record<string, any>;
  validation_errors?: Record<string, string>;
}

export interface ExportData {
  version: string;
  exported_at: string;
  export_type: string;
  settings: Record<string, any>;
  modules: Record<string, any>;
}

export interface ImportResponse {
  imported_count: number;
  failed_count: number;
  errors: string[];
}

export const settingsApi = createApi({
  reducerPath: 'settingsApi',
  baseQuery: createBaseQuery(),
  tagTypes: ['Settings'],
  endpoints: builder => ({
    getSettings: builder.query<SettingsData, void>({
      query: () => 'settings',
      providesTags: ['Settings'],
      transformResponse: (resp: any): SettingsData => {
        return resp?.data || { fields: {}, values: {} };
      },
    }),
    updateSettings: builder.mutation<SettingsData, Record<string, any>>({
      query: (body: Record<string, any>) => ({
        url: 'settings',
        method: 'POST',
        body,
      }),
      invalidatesTags: ['Settings'],
      async onQueryStarted(_, { dispatch, queryFulfilled }) {
        try {
          await queryFulfilled;
          // Invalidate related caches after successful save
          dispatch(configApi.util.invalidateTags(['Config']));
          dispatch(indexingApi.util.invalidateTags(['Index']));
          dispatch(contentGenerationApi.util.invalidateTags(['Generation']));
          dispatch(aiStatsApi.util.invalidateTags(['AIStats']));
        } catch {
          // Don't invalidate on failure
        }
      },
      transformResponse: (resp: any): SettingsData => {
        return resp?.data || { fields: {}, values: {} };
      },
    }),
    exportSettings: builder.query<ExportData, void>({
      query: () => 'settings/export',
      transformResponse: (resp: any): ExportData => {
        return resp?.data || { version: '', exported_at: '', export_type: '', settings: {}, modules: {} };
      },
    }),
    importSettings: builder.mutation<ImportResponse, { settings: ExportData }>({
      query: ({ settings }) => ({
        url: 'settings/import',
        method: 'POST',
        body: settings,
      }),
      invalidatesTags: ['Settings'],
      async onQueryStarted(_, { dispatch, queryFulfilled }) {
        try {
          await queryFulfilled;
          // Invalidate related caches after successful import
          dispatch(configApi.util.invalidateTags(['Config']));
          dispatch(indexingApi.util.invalidateTags(['Index']));
          dispatch(contentGenerationApi.util.invalidateTags(['Generation']));
          dispatch(aiStatsApi.util.invalidateTags(['AIStats']));
        } catch {
          // Don't invalidate on failure
        }
      },
      transformResponse: (resp: any): ImportResponse => {
        return resp?.data || { imported_count: 0, failed_count: 0, errors: [] };
      },
    }),
  }),
});

export const { useGetSettingsQuery, useUpdateSettingsMutation, useLazyExportSettingsQuery, useImportSettingsMutation } =
  settingsApi;
