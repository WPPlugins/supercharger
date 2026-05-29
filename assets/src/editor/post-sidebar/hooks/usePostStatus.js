/**
 * usePostStatus Hook
 *
 * Custom hook for managing post SUPERCHARGER status via REST API.
 *
 * @package Supercharger
 */

import { useState, useEffect, useCallback } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';

/**
 * Hook for fetching and managing post SUPERCHARGER status.
 *
 * @param {number} postId - The post ID.
 * @return {Object} Status data and action functions.
 */
const usePostStatus = postId => {
  const [status, setStatus] = useState(null);
  const [overrides, setOverrides] = useState([]);
  const [isLoading, setIsLoading] = useState(false);
  const [error, setError] = useState(null);
  const [lastResult, setLastResult] = useState(null);

  /**
   * Fetch post status from API.
   */
  const fetchStatus = useCallback(async () => {
    if (!postId) return;

    setIsLoading(true);
    setError(null);

    try {
      const response = await apiFetch({
        path: `/supercharger/v1/post/${postId}/status`,
      });

      if (response.success) {
        setStatus(response.data);
      } else {
        setError(response.message || 'Failed to fetch status');
      }
    } catch (err) {
      setError(err.message || 'Network error');
    } finally {
      setIsLoading(false);
    }
  }, [postId]);

  /**
   * Fetch overrides from API.
   */
  const fetchOverrides = useCallback(async () => {
    if (!postId) return;

    try {
      const response = await apiFetch({
        path: `/supercharger/v1/post/${postId}/overrides`,
      });

      if (response.success) {
        setOverrides(response.data.overrides || []);
      }
    } catch (err) {
      // Silently fail for overrides.
      console.error('Failed to fetch overrides:', err);
    }
  }, [postId]);

  /**
   * Set exclusion flags.
   *
   * @param {boolean} indexing   - Exclude from indexing.
   * @param {boolean} generation - Exclude from generation.
   */
  const setExclusion = useCallback(
    async (indexing, generation) => {
      if (!postId) return;

      setIsLoading(true);

      try {
        const response = await apiFetch({
          path: `/supercharger/v1/post/${postId}/exclude`,
          method: 'POST',
          data: { indexing, generation },
        });

        if (response.success) {
          // Refetch status to get updated data.
          await fetchStatus();
        } else {
          setError(response.message || 'Failed to update exclusion');
        }
      } catch (err) {
        setError(err.message || 'Network error');
      } finally {
        setIsLoading(false);
      }
    },
    [postId, fetchStatus]
  );

  /**
   * Trigger indexing for the post.
   *
   * @param {boolean} force - Force re-indexing.
   */
  const triggerIndexing = useCallback(
    async (force = false) => {
      if (!postId) return;

      setIsLoading(true);
      setError(null);
      setLastResult(null);

      try {
        const response = await apiFetch({
          path: `/supercharger/v1/post/${postId}/index`,
          method: 'POST',
          data: { force },
        });

        if (response.success) {
          // Store the result for feedback display.
          setLastResult({
            type: 'indexing',
            status: response.data?.status || 'success',
            message: response.data?.message || response.message,
          });
          // Refresh status after showing result.
          fetchStatus();
        } else {
          setError(response.message || 'Failed to trigger indexing');
        }
      } catch (err) {
        setError(err.message || 'Network error');
      } finally {
        setIsLoading(false);
      }
    },
    [postId, fetchStatus]
  );

  /**
   * Trigger generation for the post.
   *
   * @param {Object}  options        - Generation options.
   * @param {boolean} options.force  - Force re-generation.
   * @param {string}  options.module - Optional module slug.
   * @param {string}  options.task   - Optional task ID.
   */
  const triggerGeneration = useCallback(
    async (options = {}) => {
      if (!postId) return;

      setIsLoading(true);
      setError(null);
      setLastResult(null);

      try {
        const response = await apiFetch({
          path: `/supercharger/v1/post/${postId}/generate`,
          method: 'POST',
          data: {
            force: options.force || false,
            module: options.module || null,
            task: options.task || null,
          },
        });

        if (response.success) {
          // Store the result for feedback display.
          const data = response.data || {};
          setLastResult({
            type: 'generation',
            status: data.status || 'success',
            message: response.message,
            generated: data.generated || 0,
            skipped: data.skipped || 0,
            total: data.total || 0,
            skippedTasks: data.skipped_tasks || [],
          });
          // Refresh status after showing result.
          fetchStatus();
          fetchOverrides();

          // Dispatch custom event to notify blocks about content change.
          window.dispatchEvent(
            new CustomEvent('supercharger-content-updated', {
              detail: { postId, timestamp: Date.now() },
            })
          );
        } else {
          setError(response.message || 'Failed to trigger generation');
        }
      } catch (err) {
        setError(err.message || 'Network error');
      } finally {
        setIsLoading(false);
      }
    },
    [postId, fetchStatus, fetchOverrides]
  );

  /**
   * Save override for a task.
   *
   * @param {string}  module      - Module slug.
   * @param {string}  taskId      - Task ID.
   * @param {string}  content     - Override content.
   * @param {boolean} useOverride - Whether to use override.
   */
  const saveOverride = useCallback(
    async (module, taskId, content, useOverride) => {
      if (!postId) return;

      setIsLoading(true);

      try {
        const response = await apiFetch({
          path: `/supercharger/v1/post/${postId}/override/${module}/${taskId}`,
          method: 'POST',
          data: { content, use_override: useOverride },
        });

        if (response.success) {
          await fetchOverrides();
          await fetchStatus();

          // Dispatch custom event to notify blocks about content change.
          window.dispatchEvent(
            new CustomEvent('supercharger-content-updated', {
              detail: { postId, module, taskId, timestamp: Date.now() },
            })
          );
        } else {
          setError(response.message || 'Failed to save override');
        }
      } catch (err) {
        setError(err.message || 'Network error');
      } finally {
        setIsLoading(false);
      }
    },
    [postId, fetchOverrides, fetchStatus]
  );

  /**
   * Delete override for a task.
   *
   * @param {string} module - Module slug.
   * @param {string} taskId - Task ID.
   */
  const deleteOverride = useCallback(
    async (module, taskId) => {
      if (!postId) return;

      setIsLoading(true);

      try {
        const response = await apiFetch({
          path: `/supercharger/v1/post/${postId}/override/${module}/${taskId}`,
          method: 'DELETE',
        });

        if (response.success) {
          await fetchOverrides();
          await fetchStatus();

          // Dispatch custom event to notify blocks about content change.
          window.dispatchEvent(
            new CustomEvent('supercharger-content-updated', {
              detail: { postId, module, taskId, timestamp: Date.now() },
            })
          );
        } else {
          setError(response.message || 'Failed to delete override');
        }
      } catch (err) {
        setError(err.message || 'Network error');
      } finally {
        setIsLoading(false);
      }
    },
    [postId, fetchOverrides, fetchStatus]
  );

  /**
   * Set the per-post auto-insert override for a module.
   *
   * @param {string} module - Module slug.
   * @param {string} value  - 'inherit' | 'on' | 'off'.
   */
  const setAutoInsert = useCallback(
    async (module, value) => {
      if (!postId) return;

      setIsLoading(true);
      setError(null);

      try {
        const response = await apiFetch({
          path: `/supercharger/v1/post/${postId}/auto-insert`,
          method: 'POST',
          data: { module, value },
        });

        if (response.success) {
          await fetchStatus();
        } else {
          setError(response.message || 'Failed to update auto-insert');
        }
      } catch (err) {
        setError(err.message || 'Network error');
      } finally {
        setIsLoading(false);
      }
    },
    [postId, fetchStatus]
  );

  /**
   * Clear indexing data for the post.
   */
  const clearIndexing = useCallback(async () => {
    if (!postId) return;

    setIsLoading(true);
    setError(null);

    try {
      const response = await apiFetch({
        path: `/supercharger/v1/index/post/${postId}`,
        method: 'DELETE',
      });

      if (response.success) {
        await fetchStatus();
      } else {
        setError(response.message || 'Failed to clear indexing data');
      }
    } catch (err) {
      setError(err.message || 'Network error');
    } finally {
      setIsLoading(false);
    }
  }, [postId, fetchStatus]);

  /**
   * Clear generation data for the post.
   */
  const clearGeneration = useCallback(async () => {
    if (!postId) return;

    setIsLoading(true);
    setError(null);

    try {
      const response = await apiFetch({
        path: `/supercharger/v1/content-generation/post/${postId}`,
        method: 'DELETE',
      });

      if (response.success) {
        await fetchStatus();
        await fetchOverrides();
      } else {
        setError(response.message || 'Failed to clear generation data');
      }
    } catch (err) {
      setError(err.message || 'Network error');
    } finally {
      setIsLoading(false);
    }
  }, [postId, fetchStatus, fetchOverrides]);

  // Fetch data on mount and when postId changes.
  useEffect(() => {
    fetchStatus();
    fetchOverrides();
  }, [fetchStatus, fetchOverrides]);

  /**
   * Clear the last result message.
   */
  const clearResult = useCallback(() => {
    setLastResult(null);
  }, []);

  return {
    status,
    overrides,
    isLoading,
    error,
    lastResult,
    clearResult,
    refetch: fetchStatus,
    setExclusion,
    setAutoInsert,
    triggerIndexing,
    triggerGeneration,
    saveOverride,
    deleteOverride,
    clearIndexing,
    clearGeneration,
  };
};

export default usePostStatus;
