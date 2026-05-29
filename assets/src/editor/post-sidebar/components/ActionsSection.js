/**
 * ActionsSection Component
 *
 * Action buttons for triggering indexing and generation.
 *
 * @package Supercharger
 */

import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { PanelBody, Button, Flex, FlexItem } from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';
import { getStatusConfig, getIconPath } from '../utils/status-icons.js';

/**
 * ActionsSection component.
 *
 * @param {Object}   props            - Component props.
 * @param {Object}   props.status     - Status data from API.
 * @param {Function} props.onIndex    - Function to trigger indexing.
 * @param {Function} props.onGenerate - Function to trigger generation.
 * @param {boolean}  props.isLoading  - Loading state.
 * @param {string}   props.error      - Error message.
 * @param {Function} props.onRefresh  - Function to refresh status.
 * @return {JSX.Element} Actions section panel.
 */
const ActionsSection = ({ status, onIndex, onGenerate, isLoading, error, onRefresh }) => {
  const [actionInProgress, setActionInProgress] = useState(null);
  const [lastResult, setLastResult] = useState(null);

  if (!status) {
    return null;
  }

  const { excluded, indexing, generation } = status;
  const isIndexingExcluded = excluded?.indexing || false;
  const isGenerationExcluded = excluded?.generation || false;

  // Check if already indexed/generated.
  const isIndexed = indexing?.status === 'indexed';
  const isGenerated = generation?.status === 'complete';

  /**
   * Handle index button click.
   *
   * @param {boolean} force - Force re-index.
   */
  const handleIndex = async (force = false) => {
    setActionInProgress(force ? 'reindex' : 'index');
    setLastResult(null);

    try {
      const postId = wp.data.select('core/editor').getCurrentPostId();
      const response = await apiFetch({
        path: `/supercharger/v1/post/${postId}/index`,
        method: 'POST',
        data: { force },
      });

      if (response.success) {
        // Refresh status first, then show result.
        if (onRefresh) {
          await onRefresh();
        }
        setLastResult({
          type: 'indexing',
          success: response.data?.status !== 'skipped',
          message:
            response.message ||
            (response.data?.status === 'skipped'
              ? __('Skipped', 'supercharger')
              : __('Indexed successfully', 'supercharger')),
        });
      } else {
        setLastResult({ type: 'indexing', success: false, message: response.message || __('Failed', 'supercharger') });
      }
    } catch (err) {
      setLastResult({ type: 'indexing', success: false, message: err.message || __('Error', 'supercharger') });
    }

    setActionInProgress(null);
  };

  /**
   * Handle generate button click.
   *
   * @param {boolean} force - Force regenerate.
   */
  const handleGenerate = async (force = false) => {
    setActionInProgress(force ? 'regenerate' : 'generate');
    setLastResult(null);

    try {
      const postId = wp.data.select('core/editor').getCurrentPostId();
      const response = await apiFetch({
        path: `/supercharger/v1/post/${postId}/generate`,
        method: 'POST',
        data: { force, module: null, task: null },
      });

      if (response.success) {
        const data = response.data || {};

        // Refresh status first.
        if (onRefresh) {
          await onRefresh();
        }

        // Check for nested error in results (e.g., spending limit).
        if (data.results && data.results.success === false && data.results.error) {
          setLastResult({
            type: 'generation',
            success: false,
            message: data.results.error,
          });
          setActionInProgress(null);
          return;
        }

        let message = response.message || __('Completed', 'supercharger');

        // Build detailed message.
        const parts = [];
        if (data.generated > 0) {
          parts.push(sprintf(__('%d generated', 'supercharger'), data.generated));
        }
        if (data.skipped > 0) {
          parts.push(sprintf(__('%d skipped', 'supercharger'), data.skipped));
        }
        if (parts.length > 0) {
          message = parts.join(', ');
        }

        // Success if not all skipped (some generated or nothing to do).
        const isSuccess =
          data.status === 'success' || data.generated > 0 || (data.skipped === 0 && data.generated === 0);
        setLastResult({
          type: 'generation',
          success: isSuccess,
          message,
          skippedTasks: data.skipped_tasks || [],
        });
      } else {
        setLastResult({
          type: 'generation',
          success: false,
          message: response.message || __('Failed', 'supercharger'),
        });
      }
    } catch (err) {
      setLastResult({ type: 'generation', success: false, message: err.message || __('Error', 'supercharger') });
    }

    setActionInProgress(null);
  };

  /**
   * Render result message.
   *
   * @param {Object}   result  - Result object.
   * @param {Function} onClear - Clear callback.
   * @return {JSX.Element|null} Result element.
   */
  const renderResult = (result, onClear) => {
    if (!result) {
      return null;
    }

    const status = result.success ? 'success' : 'error';
    const config = getStatusConfig(status);
    const bgColor = result.success ? '#edfaef' : '#fcf0e3';
    const borderColor = config.color;
    const iconPath = getIconPath(config.icon);

    return (
      <div
        style={{
          marginBottom: '12px',
          padding: '8px 10px',
          backgroundColor: bgColor,
          borderLeft: `3px solid ${borderColor}`,
          borderRadius: '2px',
          fontSize: '12px',
        }}
      >
        <div style={{ display: 'flex', alignItems: 'flex-start', gap: '6px' }}>
          <svg
            viewBox="0 0 20 20"
            width="16"
            height="16"
            fill={config.color}
            style={{ flexShrink: 0, marginTop: '1px' }}
          >
            <path d={iconPath} />
          </svg>
          <div style={{ flex: 1 }}>
            <span style={{ color: config.color }}>{result.message}</span>
            {result.skippedTasks && result.skippedTasks.length > 0 && (
              <ul style={{ margin: '6px 0 0', paddingLeft: '14px', fontSize: '11px', color: '#bd5b00' }}>
                {result.skippedTasks.map((task, i) => (
                  <li key={i}>
                    {task.title}: {task.reason}
                  </li>
                ))}
              </ul>
            )}
          </div>
          <button
            type="button"
            onClick={onClear}
            style={{
              background: 'none',
              border: 'none',
              padding: '0',
              cursor: 'pointer',
              color: '#757575',
              fontSize: '16px',
              lineHeight: '1',
            }}
          >
            ×
          </button>
        </div>
      </div>
    );
  };

  return (
    <PanelBody title={__('Actions', 'supercharger')} initialOpen={true}>
      {/* Result message at the top */}
      {renderResult(lastResult, () => setLastResult(null))}

      {error && (
        <div
          style={{
            marginBottom: '12px',
            padding: '8px 10px',
            backgroundColor: '#fcf0f1',
            borderLeft: '3px solid #d63638',
            borderRadius: '2px',
            fontSize: '12px',
            color: '#d63638',
          }}
        >
          {error}
        </div>
      )}

      {/* Indexing Actions */}
      {!isIndexingExcluded && (
        <div style={{ marginBottom: '16px' }}>
          <p style={{ margin: '0 0 8px', fontWeight: '600', fontSize: '12px' }}>{__('Indexing', 'supercharger')}</p>
          <Flex gap={2} wrap>
            {!isIndexed && (
              <FlexItem>
                <Button
                  variant="secondary"
                  onClick={() => handleIndex(false)}
                  disabled={isLoading || actionInProgress}
                  isBusy={actionInProgress === 'index'}
                >
                  {__('Index Now', 'supercharger')}
                </Button>
              </FlexItem>
            )}
            {isIndexed && (
              <FlexItem>
                <Button
                  variant="secondary"
                  onClick={() => handleIndex(true)}
                  disabled={isLoading || actionInProgress}
                  isBusy={actionInProgress === 'reindex'}
                >
                  {__('Re-index', 'supercharger')}
                </Button>
              </FlexItem>
            )}
          </Flex>
        </div>
      )}

      {/* Generation Actions */}
      {!isGenerationExcluded && (
        <div>
          <p style={{ margin: '0 0 8px', fontWeight: '600', fontSize: '12px' }}>{__('Generation', 'supercharger')}</p>
          <Flex gap={2} wrap>
            {!isGenerated && (
              <FlexItem>
                <Button
                  variant="secondary"
                  onClick={() => handleGenerate(false)}
                  disabled={isLoading || actionInProgress}
                  isBusy={actionInProgress === 'generate'}
                >
                  {__('Generate Now', 'supercharger')}
                </Button>
              </FlexItem>
            )}
            {isGenerated && (
              <FlexItem>
                <Button
                  variant="secondary"
                  onClick={() => handleGenerate(true)}
                  disabled={isLoading || actionInProgress}
                  isBusy={actionInProgress === 'regenerate'}
                >
                  {__('Regenerate', 'supercharger')}
                </Button>
              </FlexItem>
            )}
          </Flex>
        </div>
      )}

      {/* Show message if both excluded */}
      {isIndexingExcluded && isGenerationExcluded && (
        <p style={{ color: '#757575', fontSize: '13px', margin: 0 }}>
          {__('This post is excluded from indexing and generation.', 'supercharger')}
        </p>
      )}
    </PanelBody>
  );
};

export default ActionsSection;
