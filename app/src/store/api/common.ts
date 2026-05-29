import { fetchBaseQuery } from '@reduxjs/toolkit/query/react';
import type { BaseQueryFn, FetchArgs, FetchBaseQueryError } from '@reduxjs/toolkit/query';
import { WP_Data } from '@/lib/wp-data';

export const createBaseQuery = (): BaseQueryFn<string | FetchArgs, unknown, FetchBaseQueryError> => {
  const apiUrl = WP_Data.apiUrl || import.meta.env.VITE_API_URL;
  const isRestRouteFormat = apiUrl?.includes('rest_route=');

  const baseFetch = fetchBaseQuery({
    baseUrl: apiUrl ? (apiUrl.endsWith('/') ? apiUrl : apiUrl + '/') : '/',
    credentials: 'include',
    prepareHeaders: (headers: Headers) => {
      if (WP_Data.nonce) {
        headers.set('X-WP-Nonce', WP_Data.nonce);
      }
      headers.set('Accept', 'application/json');
      return headers;
    },
  });

  // Wrapper to handle rest_route format
  return async (args, api, extraOptions) => {
    let finalArgs = args;

    // Handle rest_route format - convert params to proper format
    if (isRestRouteFormat && typeof args === 'object' && 'url' in args) {
      const url = args.url as string;
      const params = (args as any).params;

      if (params && Object.keys(params).length > 0) {
        const queryParams = new URLSearchParams();
        Object.entries(params).forEach(([key, value]) => {
          if (value !== undefined && value !== null && value !== '') {
            queryParams.append(key, String(value));
          }
        });

        // For rest_route format, append params with & instead of ?
        finalArgs = {
          ...args,
          url: `${url}${queryParams.toString() ? `&${queryParams}` : ''}`,
          params: undefined, // Remove params since we added them to URL
        };
      }
    }

    return baseFetch(finalArgs, api, extraOptions);
  };
};

// Helper function for WordPress REST API URL building
export const buildWpRestUrl = (endpoint: string, params?: Record<string, any>): string => {
  const apiUrl = WP_Data.apiUrl || import.meta.env.VITE_API_URL || '';

  // Handle WordPress rest_route format
  if (apiUrl.includes('rest_route=')) {
    const baseUrl = apiUrl.endsWith('/') ? apiUrl : apiUrl + '/';
    let url = `${baseUrl}${endpoint}`;

    if (params && Object.keys(params).length > 0) {
      const queryParams = new URLSearchParams();
      Object.entries(params).forEach(([key, value]) => {
        if (value !== undefined && value !== null && value !== '') {
          queryParams.append(key, value.toString());
        }
      });
      if (queryParams.toString()) {
        url += `&${queryParams}`;
      }
    }

    return url;
  }

  // Default REST API format
  let url = `${apiUrl}${endpoint}`;
  if (params && Object.keys(params).length > 0) {
    const queryParams = new URLSearchParams();
    Object.entries(params).forEach(([key, value]) => {
      if (value !== undefined && value !== null && value !== '') {
        queryParams.append(key, value.toString());
      }
    });
    if (queryParams.toString()) {
      url += `?${queryParams}`;
    }
  }

  return url;
};
