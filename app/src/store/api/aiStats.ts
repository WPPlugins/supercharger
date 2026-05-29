import { createApi } from '@reduxjs/toolkit/query/react';
import { createBaseQuery } from './common';

export interface AIStats {
  todaysCost: number;
  dailyLimit: number;
  usagePercentage: number;
  totalRequests: number;
  embeddingRequests: number;
  chatRequests: number;
  totalTokens: number;
  status: 'healthy' | 'moderate' | 'warning' | 'critical';
  isConfigured: boolean;
  isDryRunMode: boolean;
}

export const aiStatsApi = createApi({
  reducerPath: 'aiStatsApi',
  baseQuery: createBaseQuery(),
  tagTypes: ['AIStats'],
  endpoints: builder => ({
    getAIStats: builder.query<AIStats, void>({
      query: () => 'ai-stats',
      providesTags: ['AIStats'],
      transformResponse: (resp: any): AIStats => {
        const data = resp?.data || {};
        return {
          todaysCost: data.todaysCost ?? 0,
          dailyLimit: data.dailyLimit ?? 0,
          usagePercentage: data.usagePercentage ?? 0,
          totalRequests: data.totalRequests ?? 0,
          embeddingRequests: data.embeddingRequests ?? 0,
          chatRequests: data.chatRequests ?? 0,
          totalTokens: data.totalTokens ?? 0,
          status: data.status ?? 'healthy',
          isConfigured: data.isConfigured ?? false,
          isDryRunMode: data.isDryRunMode ?? false,
        };
      },
    }),
  }),
});

export const { useGetAIStatsQuery } = aiStatsApi;
