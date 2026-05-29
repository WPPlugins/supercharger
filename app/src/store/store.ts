import { configureStore } from '@reduxjs/toolkit';
import { setupListeners } from '@reduxjs/toolkit/query';
import { settingsApi } from './api/settings';
import { modulesApi } from './api/modules';
import { indexingApi } from './api/indexing';
import { statsApi } from './api/stats';
import { configApi } from './api/config';
import { aiStatsApi } from './api/aiStats';
import { logsApi } from './api/logs';
import { contentGenerationApi } from './api/contentGeneration';
import { previewApi } from './api/preview';
// @PRO_START
import { licenseApi } from './api/license';
// @PRO_END
import { cleanupApi } from './api/cleanup';

export const store = configureStore({
  reducer: {
    [settingsApi.reducerPath]: settingsApi.reducer,
    [modulesApi.reducerPath]: modulesApi.reducer,
    [indexingApi.reducerPath]: indexingApi.reducer,
    [statsApi.reducerPath]: statsApi.reducer,
    [configApi.reducerPath]: configApi.reducer,
    [aiStatsApi.reducerPath]: aiStatsApi.reducer,
    [logsApi.reducerPath]: logsApi.reducer,
    [contentGenerationApi.reducerPath]: contentGenerationApi.reducer,
    [previewApi.reducerPath]: previewApi.reducer,
    // @PRO_START
    [licenseApi.reducerPath]: licenseApi.reducer,
    // @PRO_END
    [cleanupApi.reducerPath]: cleanupApi.reducer,
  },
  middleware: getDefault =>
    getDefault().concat(
      settingsApi.middleware,
      modulesApi.middleware,
      indexingApi.middleware,
      statsApi.middleware,
      configApi.middleware,
      aiStatsApi.middleware,
      logsApi.middleware,
      contentGenerationApi.middleware,
      previewApi.middleware,
      // @PRO_START
      licenseApi.middleware,
      // @PRO_END
      cleanupApi.middleware
    ),
  // Enable Redux devTools when not in production or when running the watch build
  devTools: import.meta.env.MODE !== 'production' || import.meta.env.VITE_WATCH_MODE === '1',
});

// Setup listeners for automatic refetching
setupListeners(store.dispatch);

export type RootState = ReturnType<typeof store.getState>;
export type AppDispatch = typeof store.dispatch;
