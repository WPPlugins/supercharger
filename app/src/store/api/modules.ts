import { createApi } from '@reduxjs/toolkit/query/react';
import { createBaseQuery } from './common';

export interface ModulesItem {
  slug: string;
  title: string;
  description: string;
  version: string;
  license: 'free' | 'pro' | 'enterprise';
  enabled: boolean;
  status: 'active' | 'inactive';
  hasSettings: boolean;
  icon?: string;
  category?: string;
  badge?: 'new' | 'hot' | 'beta' | 'experimental' | 'updated';
}

export const modulesApi = createApi({
  reducerPath: 'modulesApi',
  baseQuery: createBaseQuery(),
  tagTypes: ['Modules'],
  endpoints: builder => ({
    getModules: builder.query<ModulesItem[], void>({
      query: () => 'modules',
      providesTags: ['Modules'],
      transformResponse: (resp: any): ModulesItem[] => {
        const list = resp?.data || [];
        return list.map((m: any) => ({
          slug: m.slug,
          title: m.title,
          description: m.description,
          version: m.version,
          license: (m.license as string) || 'free',
          enabled: !!m.enabled,
          status: m.status ?? (m.enabled ? 'active' : 'inactive'),
          hasSettings: !!m.hasSettings,
          icon: typeof m.icon === 'string' ? m.icon : undefined,
          category: typeof m.category === 'string' ? m.category : undefined,
          badge:
            typeof m.badge === 'string' ? (m.badge as 'new' | 'hot' | 'beta' | 'experimental' | 'updated') : undefined,
        }));
      },
    }),
    enableModule: builder.mutation<{ success: boolean }, { slug: string }>({
      query: ({ slug }: { slug: string }) => ({
        url: `modules/${slug}/enable`,
        method: 'POST',
      }),
      invalidatesTags: ['Modules'],
    }),
    disableModule: builder.mutation<{ success: boolean }, { slug: string }>({
      query: ({ slug }: { slug: string }) => ({
        url: `modules/${slug}/disable`,
        method: 'POST',
      }),
      invalidatesTags: ['Modules'],
    }),
  }),
});

export const { useGetModulesQuery, useEnableModuleMutation, useDisableModuleMutation } = modulesApi;
