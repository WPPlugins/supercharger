import { createApi } from '@reduxjs/toolkit/query/react';
import { createBaseQuery } from './common';

export interface PreviewPost {
  id: number;
  title: string;
  excerpt: string;
  post_type: string;
  edit_link: string;
  permalink: string;
  modified_gmt: string;
}

export interface PreviewPostsResponse {
  posts: PreviewPost[];
  count: number;
  message?: string;
}

export interface PreviewRenderResponse {
  preview_url: string;
  mode: 'real' | 'dummy';
  post_id: number | null;
  post_title?: string;
}

export interface PreparePreviewRequest {
  moduleSlug: string;
  settings: Record<string, any>;
}

export interface PreparePreviewResponse {
  preview_token: string;
  expires_in: number;
}

export const previewApi = createApi({
  reducerPath: 'previewApi',
  baseQuery: createBaseQuery(),
  tagTypes: ['Preview'],
  endpoints: builder => ({
    // Get posts with generated content for a module
    getPreviewPosts: builder.query<PreviewPostsResponse, { moduleSlug: string }>({
      query: ({ moduleSlug }) => `preview/${moduleSlug}/posts`,
      transformResponse: (resp: any): PreviewPostsResponse => {
        return {
          posts: resp?.data?.posts || [],
          count: resp?.data?.count || 0,
          message: resp?.data?.message,
        };
      },
      providesTags: (_result, _error, { moduleSlug }) => [{ type: 'Preview', id: moduleSlug }],
    }),

    // Get preview render URL
    getPreviewRender: builder.query<
      PreviewRenderResponse,
      { moduleSlug: string; postId?: number; mode?: 'real' | 'dummy' }
    >({
      query: ({ moduleSlug, postId, mode = 'real' }) => {
        const params: Record<string, string> = { mode };
        if (postId) {
          params.post_id = postId.toString();
        }

        return {
          url: `preview/${moduleSlug}/render`,
          params,
        };
      },
      transformResponse: (resp: any): PreviewRenderResponse => {
        return {
          preview_url: resp?.data?.preview_url || '',
          mode: resp?.data?.mode || 'real',
          post_id: resp?.data?.post_id || null,
          post_title: resp?.data?.post_title,
        };
      },
      providesTags: (_result, _error, { moduleSlug, postId, mode }) => [
        { type: 'Preview', id: `${moduleSlug}-${mode}-${postId || 'no-post'}` },
      ],
    }),

    // Prepare preview with temporary settings for live preview
    preparePreview: builder.mutation<PreparePreviewResponse, PreparePreviewRequest>({
      query: ({ moduleSlug, settings }) => ({
        url: `preview/${moduleSlug}/prepare`,
        method: 'POST',
        body: settings,
      }),
      transformResponse: (resp: any): PreparePreviewResponse => {
        return {
          preview_token: resp?.data?.preview_token || '',
          expires_in: resp?.data?.expires_in || 30,
        };
      },
    }),
  }),
});

export const { useGetPreviewPostsQuery, useGetPreviewRenderQuery, usePreparePreviewMutation } = previewApi;
