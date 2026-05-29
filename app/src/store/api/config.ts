import { createApi } from '@reduxjs/toolkit/query/react';
import { createBaseQuery } from './common';

export interface AppConfig {
  hasApiKey: boolean;
  license: 'free' | 'pro';
  openaiStatus: 'connected' | 'not_configured' | 'error';
  /** Whether the Supercharger Pro plugin is installed and active. */
  hasPro: boolean;
}

export const configApi = createApi({
  reducerPath: 'configApi',
  baseQuery: createBaseQuery(),
  tagTypes: ['Config'],
  endpoints: builder => ({
    getConfig: builder.query<AppConfig, void>({
      query: () => 'config',
      providesTags: ['Config'],
      transformResponse: (resp: any): AppConfig => {
        const data = resp?.data || {};
        return {
          hasApiKey: data.hasApiKey ?? false,
          license: data.license ?? 'free',
          openaiStatus: data.openaiStatus ?? 'not_configured',
          hasPro: data.hasPro === true,
        };
      },
    }),
  }),
});

export const { useGetConfigQuery } = configApi;
