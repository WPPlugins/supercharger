import { createApi } from '@reduxjs/toolkit/query/react';
import { createBaseQuery } from './common';
import { configApi } from './config';
import { indexingApi } from './indexing';
import { contentGenerationApi } from './contentGeneration';
import { statsApi } from './stats';
import { modulesApi } from './modules';
import type { LicenseStatus, LicenseSource } from '@/lib/license';

// API response types
interface LicenseStatusResponse {
  data: LicenseStatus;
}

interface LicenseActivateRequest {
  license_key: string;
  license_type: LicenseSource;
}

interface LicenseActivateResponse {
  data: {
    message: string;
    license: LicenseStatus;
  };
}

interface LicenseDeactivateResponse {
  data: {
    message: string;
    license: LicenseStatus;
  };
}

interface LicenseCheckResponse {
  data: {
    valid: boolean;
    message: string;
    license: LicenseStatus;
  };
}

interface NewsletterSubscribeRequest {
  email: string;
}

interface NewsletterSubscribeResponse {
  data: {
    subscribed: boolean;
    message: string;
  };
}

export const licenseApi = createApi({
  reducerPath: 'licenseApi',
  baseQuery: createBaseQuery(),
  tagTypes: ['License'],
  endpoints: builder => ({
    // Get license status
    getLicenseStatus: builder.query<LicenseStatus, void>({
      query: () => ({
        url: 'license/status',
        method: 'GET',
      }),
      transformResponse: (response: LicenseStatusResponse) => response.data,
      providesTags: ['License'],
    }),

    // Activate license
    activateLicense: builder.mutation<LicenseActivateResponse['data'], LicenseActivateRequest>({
      query: body => ({
        url: 'license/activate',
        method: 'POST',
        body,
      }),
      transformResponse: (response: LicenseActivateResponse) => response.data,
      invalidatesTags: ['License'],
      async onQueryStarted(_, { dispatch, queryFulfilled }) {
        await queryFulfilled;
        // Invalidate all caches that depend on license status
        dispatch(configApi.util.invalidateTags(['Config']));
        dispatch(indexingApi.util.invalidateTags(['Index', 'Activity']));
        dispatch(contentGenerationApi.util.invalidateTags(['Generation', 'Activity']));
        dispatch(statsApi.util.invalidateTags(['Stats', 'Dashboard', 'Favorites']));
        dispatch(modulesApi.util.invalidateTags(['Modules']));
      },
    }),

    // Deactivate license
    deactivateLicense: builder.mutation<LicenseDeactivateResponse['data'], void>({
      query: () => ({
        url: 'license/deactivate',
        method: 'POST',
      }),
      transformResponse: (response: LicenseDeactivateResponse) => response.data,
      invalidatesTags: ['License'],
      async onQueryStarted(_, { dispatch, queryFulfilled }) {
        await queryFulfilled;
        // Invalidate all caches that depend on license status
        dispatch(configApi.util.invalidateTags(['Config']));
        dispatch(indexingApi.util.invalidateTags(['Index', 'Activity']));
        dispatch(contentGenerationApi.util.invalidateTags(['Generation', 'Activity']));
        dispatch(statsApi.util.invalidateTags(['Stats', 'Dashboard', 'Favorites']));
        dispatch(modulesApi.util.invalidateTags(['Modules']));
      },
    }),

    // Check license with server
    checkLicense: builder.mutation<LicenseCheckResponse['data'], void>({
      query: () => ({
        url: 'license/check',
        method: 'POST',
      }),
      transformResponse: (response: LicenseCheckResponse) => response.data,
      invalidatesTags: ['License'],
    }),

    // Subscribe to newsletter
    subscribeNewsletter: builder.mutation<NewsletterSubscribeResponse['data'], NewsletterSubscribeRequest>({
      query: body => ({
        url: 'license/subscribe',
        method: 'POST',
        body,
      }),
      transformResponse: (response: NewsletterSubscribeResponse) => response.data,
    }),
  }),
});

export const {
  useGetLicenseStatusQuery,
  useActivateLicenseMutation,
  useDeactivateLicenseMutation,
  useCheckLicenseMutation,
  useSubscribeNewsletterMutation,
} = licenseApi;
