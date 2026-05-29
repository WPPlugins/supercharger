import { createApi } from '@reduxjs/toolkit/query/react';
import { createBaseQuery, buildWpRestUrl } from './common';

export type Period = 'today' | '7d' | '30d' | 'all';

export interface DateRange {
  from: string;
  to: string;
}

export interface TrackedMetrics {
  impressions: boolean;
  clicks: boolean;
  read_time: boolean;
}

export interface ModuleStats {
  impressions: number;
  unique_visitors?: number;
  clicks: number;
  ctr: number;
  // Read time metrics (for modules that track read_time).
  avg_read_time?: number;
  total_read_time?: number;
}

export interface OverallStats {
  impressions: number;
  unique_visitors: number;
  clicks: number;
  ctr: number;
  avg_read_time: number;
  total_read_time: number;
  read_sessions: number;
  active_modules: number;
}

export type ChangeSeverity = 'none' | 'soft' | 'significant';

export interface StatChange {
  value: number;
  direction: 'up' | 'down' | 'neutral';
  is_positive?: boolean;
  severity?: ChangeSeverity;
  label: string;
  tooltip?: string;
  description?: string;
}

export interface MetricDefinition {
  title: string;
  description: string;
}

export type MetricDefinitions = Record<string, MetricDefinition>;

export interface StatsChanges {
  impressions: StatChange;
  unique_visitors: StatChange;
  clicks: StatChange;
  ctr: StatChange;
  avg_read_time?: StatChange;
  total_read_time?: StatChange;
}

export interface ModuleWithStats {
  slug: string;
  title: string;
  category: string;
  icon: string | null;
  enabled: boolean;
  license: string;
  accessible: boolean;
  tracked_metrics: TrackedMetrics;
  stats: ModuleStats;
}

export interface DashboardCard {
  slug: string;
  title: string;
  icon: string | null;
  enabled: boolean;
  license: string;
  accessible: boolean;
  tracked_metrics: TrackedMetrics;
  impressions: number;
  unique_visitors: number;
  // Click-based metrics (for modules that track clicks).
  clicks?: number;
  ctr?: number;
  // Read time metrics (for modules that track read_time).
  avg_read_time?: number;
  total_read_time?: number;
}

export interface TimeSeriesPoint {
  impressions: number;
  clicks: number;
  read_time: number;
}

export type InsightSentiment = 'positive' | 'attention' | 'neutral' | 'empty';

export interface Insights {
  sentiment: InsightSentiment;
  headline: string;
  advice: string;
}

export interface OverallStatsResponse {
  stats: OverallStats;
  previous_stats: OverallStats | null;
  changes: StatsChanges | null;
  insights: Insights;
  has_any_data: boolean;
  metric_definitions: MetricDefinitions;
  period: Period;
  range: DateRange;
}

export interface ModulesStatsResponse {
  modules: ModuleWithStats[];
  period: Period;
  range: DateRange;
}

export interface TimeSeriesResponse {
  series: Record<string, TimeSeriesPoint>;
  module: string;
  tracked_metrics: TrackedMetrics | null;
  period: Period;
  range: DateRange;
}

export interface FavoritesResponse {
  favorites: string[];
}

export interface DashboardDataResponse {
  cards: DashboardCard[];
  overall: OverallStats;
  changes: StatsChanges | null;
  metric_definitions: MetricDefinitions;
  favorites: string[];
  has_user_favorites: boolean;
  period: Period;
  range: DateRange;
}

export interface ToggleFavoriteResponse {
  success: boolean;
  module: string;
  is_favorite: boolean;
  favorites: string[];
}

export interface ClearStatsResponse {
  success: boolean;
  message: string;
}

export const statsApi = createApi({
  reducerPath: 'statsApi',
  baseQuery: createBaseQuery(),
  tagTypes: ['Stats', 'Favorites', 'Dashboard'],
  endpoints: builder => ({
    // Get overall statistics
    getOverallStats: builder.query<OverallStatsResponse, Period>({
      query: period => ({
        url: buildWpRestUrl('stats', { period }),
        credentials: 'include' as const,
      }),
      providesTags: ['Stats'],
      transformResponse: (resp: any): OverallStatsResponse => {
        const data = resp?.data || resp || {};
        return {
          stats: data.stats || { impressions: 0, unique_visitors: 0, clicks: 0, ctr: 0, avg_read_time: 0, total_read_time: 0, read_sessions: 0, active_modules: 0 },
          previous_stats: data.previous_stats || null,
          changes: data.changes || null,
          insights: data.insights || { sentiment: 'empty', headline: '', advice: '' },
          has_any_data: data.has_any_data ?? false,
          metric_definitions: data.metric_definitions || {},
          period: data.period || '7d',
          range: data.range || { from: '', to: '' },
        };
      },
    }),

    // Get stats by module
    getModulesStats: builder.query<ModulesStatsResponse, Period>({
      query: period => ({
        url: buildWpRestUrl('stats/modules', { period }),
        credentials: 'include' as const,
      }),
      providesTags: ['Stats'],
      transformResponse: (resp: any): ModulesStatsResponse => {
        return resp?.data || resp || { modules: {}, period: '7d', range: { from: '', to: '' } };
      },
    }),

    // Get time series data for charts
    getTimeSeries: builder.query<TimeSeriesResponse, { period: Period; module?: string }>({
      query: ({ period, module }) => ({
        url: buildWpRestUrl('stats/series', { period, module: module || '' }),
        credentials: 'include' as const,
      }),
      providesTags: ['Stats'],
      transformResponse: (resp: any): TimeSeriesResponse => {
        return resp?.data || resp || { series: {}, module: 'all', period: '7d', range: { from: '', to: '' } };
      },
    }),

    // Get favorites
    getFavorites: builder.query<FavoritesResponse, void>({
      query: () => ({
        url: buildWpRestUrl('stats/favorites'),
        credentials: 'include' as const,
      }),
      providesTags: ['Favorites'],
      transformResponse: (resp: any): FavoritesResponse => {
        return resp?.data || resp || { favorites: [] };
      },
    }),

    // Set favorites
    setFavorites: builder.mutation<FavoritesResponse, string[]>({
      query: modules => ({
        url: buildWpRestUrl('stats/favorites'),
        method: 'POST',
        credentials: 'include' as const,
        body: { modules },
      }),
      invalidatesTags: ['Favorites', 'Dashboard'],
      transformResponse: (resp: any): FavoritesResponse => {
        return resp?.data || resp || { favorites: [] };
      },
    }),

    // Toggle single favorite
    toggleFavorite: builder.mutation<ToggleFavoriteResponse, string>({
      query: module => ({
        url: buildWpRestUrl('stats/favorites/toggle'),
        method: 'POST',
        credentials: 'include' as const,
        body: { module },
      }),
      invalidatesTags: ['Favorites', 'Dashboard'],
      transformResponse: (resp: any): ToggleFavoriteResponse => {
        return resp?.data || resp || { success: false, module: '', is_favorite: false, favorites: [] };
      },
    }),

    // Get dashboard data (favorites with stats)
    getDashboardData: builder.query<DashboardDataResponse, Period>({
      query: period => ({
        url: buildWpRestUrl('stats/dashboard', { period }),
        credentials: 'include' as const,
      }),
      providesTags: ['Dashboard', 'Stats', 'Favorites'],
      transformResponse: (resp: any): DashboardDataResponse => {
        const data = resp?.data || resp || {};
        return {
          cards: data.cards || [],
          overall: data.overall || { impressions: 0, unique_visitors: 0, clicks: 0, ctr: 0, avg_read_time: 0, total_read_time: 0, read_sessions: 0, active_modules: 0 },
          changes: data.changes || null,
          metric_definitions: data.metric_definitions || {},
          favorites: data.favorites || [],
          has_user_favorites: data.has_user_favorites || false,
          period: data.period || '7d',
          range: data.range || { from: '', to: '' },
        };
      },
    }),

    // Clear all statistics
    clearStats: builder.mutation<ClearStatsResponse, void>({
      query: () => ({
        url: buildWpRestUrl('stats/clear'),
        method: 'DELETE',
        credentials: 'include' as const,
      }),
      invalidatesTags: ['Stats', 'Dashboard'],
      transformResponse: (resp: any): ClearStatsResponse => {
        // API returns { success: boolean, message: string } directly
        if (typeof resp?.success === 'boolean') {
          return resp;
        }
        return resp?.data || { success: false, message: '' };
      },
    }),
  }),
});

export const {
  useGetOverallStatsQuery,
  useGetModulesStatsQuery,
  useGetTimeSeriesQuery,
  useGetFavoritesQuery,
  useSetFavoritesMutation,
  useToggleFavoriteMutation,
  useGetDashboardDataQuery,
  useClearStatsMutation,
} = statsApi;
