/**
 * StatusSection Component
 *
 * Displays post indexing and generation status.
 *
 * @package Supercharger
 */

import { __ } from '@wordpress/i18n';
import { PanelBody, Spinner, Flex, FlexItem, Button } from '@wordpress/components';
import { getStatusConfig, getIconPath } from '../utils/status-icons.js';

/**
 * Status icon component.
 *
 * @param {Object} props        - Component props.
 * @param {string} props.status - Status value.
 * @param {number} props.size   - Icon size in pixels.
 * @return {JSX.Element} Status icon.
 */
const StatusIcon = ({ status, size = 16 }) => {
  const config = getStatusConfig(status);
  const path = getIconPath(config.icon);

  return (
    <svg
      viewBox="0 0 24 24"
      width={size}
      height={size}
      fill="none"
      stroke={config.color}
      strokeWidth="2"
      strokeLinecap="round"
      strokeLinejoin="round"
      style={{ display: 'inline-block', verticalAlign: 'middle' }}
    >
      <path d={path} />
    </svg>
  );
};

/**
 * Status row component.
 *
 * @param {Object}   props - Component props.
 * @param {string}   props.label - Row label.
 * @param {string}   props.status - Status value.
 * @param {string}   props.statusLabel - Status display label.
 * @param {string}   props.date - Optional date string.
 * @param {string}   props.reason - Optional reason for skipped status.
 * @param {Function} props.onClear - Optional callback for clear button.
 * @param {boolean}  props.showClear - Whether to show clear button.
 * @param {boolean}  props.isLoading - Loading state.
 * @return {JSX.Element} Status row.
 */
const StatusRow = ({ label, status, statusLabel, date, reason, onClear, showClear, isLoading }) => {
  const handleClear = () => {
    if (onClear && window.confirm(__('Are you sure you want to clear this data?', 'supercharger'))) {
      onClear();
    }
  };

  return (
    <div style={{ marginBottom: '8px' }}>
      <Flex justify="space-between" align="center">
        <FlexItem>
          <strong>{label}</strong>
        </FlexItem>
        <FlexItem>
          <Flex align="center" gap={2}>
            <StatusIcon status={status} />
            <span>{statusLabel}</span>
            {date && <span style={{ color: '#757575', fontSize: '12px' }}>({date})</span>}
            {showClear && onClear && (
              <Button
                icon="trash"
                label={__('Clear', 'supercharger')}
                onClick={handleClear}
                disabled={isLoading}
                isDestructive
                size="small"
                style={{
                  minWidth: 'auto',
                  padding: '0 4px',
                  height: '20px',
                }}
              />
            )}
          </Flex>
        </FlexItem>
      </Flex>
      {reason && <p style={{ color: '#bd5b00', fontSize: '11px', margin: '4px 0 0', fontStyle: 'italic' }}>{reason}</p>}
    </div>
  );
};

/**
 * StatusSection component.
 *
 * @param {Object}   props - Component props.
 * @param {Object}   props.status - Status data from API.
 * @param {boolean}  props.isLoading - Loading state.
 * @param {Function} props.onClearIndexing - Callback to clear indexing data.
 * @param {Function} props.onClearGeneration - Callback to clear generation data.
 * @return {JSX.Element} Status section panel.
 */
const StatusSection = ({ status, isLoading, onClearIndexing, onClearGeneration }) => {
  if (isLoading && !status) {
    return (
      <PanelBody title={__('Status', 'supercharger')} initialOpen={true}>
        <Flex justify="center">
          <Spinner />
        </Flex>
      </PanelBody>
    );
  }

  if (!status) {
    return null;
  }

  const { indexing, generation, excluded } = status;

  /**
   * Get indexing status label.
   *
   * @return {Object} Status, label, and optional reason.
   */
  const getIndexingStatus = () => {
    if (excluded?.indexing) {
      return { status: 'excluded', label: __('Excluded', 'supercharger') };
    }
    if (indexing?.status === 'indexed') {
      return { status: 'indexed', label: __('Indexed', 'supercharger') };
    }
    if (indexing?.status === 'skipped') {
      return {
        status: 'skipped',
        label: __('Skipped', 'supercharger'),
        reason: indexing?.message,
      };
    }
    if (indexing?.status === 'error') {
      return { status: 'error', label: __('Error', 'supercharger') };
    }
    return { status: 'pending', label: __('Not indexed', 'supercharger') };
  };

  /**
   * Get generation status label.
   *
   * @return {Object} Status and label.
   */
  const getGenerationStatus = () => {
    if (excluded?.generation) {
      return { status: 'excluded', label: __('Excluded', 'supercharger') };
    }
    if (generation?.completed > 0) {
      const label = `${generation.completed}/${generation.total}`;
      return { status: 'generated', label };
    }
    return { status: 'pending', label: __('Not generated', 'supercharger') };
  };

  const indexingInfo = getIndexingStatus();
  const generationInfo = getGenerationStatus();

  // Show clear button only when there's data to clear.
  const canClearIndexing = indexing?.status === 'indexed';
  const canClearGeneration = generation?.completed > 0;

  /**
   * Format date for display.
   *
   * @param {string} dateStr - Date string.
   * @return {string|null} Formatted date.
   */
  const formatDate = dateStr => {
    if (!dateStr) return null;
    const date = new Date(dateStr);
    return date.toLocaleDateString();
  };

  return (
    <PanelBody title={__('Status', 'supercharger')} initialOpen={true}>
      <StatusRow
        label={__('Indexing', 'supercharger')}
        status={indexingInfo.status}
        statusLabel={indexingInfo.label}
        date={formatDate(indexing?.indexed_at)}
        reason={indexingInfo.reason}
        onClear={onClearIndexing}
        showClear={canClearIndexing}
        isLoading={isLoading}
      />
      <StatusRow
        label={__('Generation', 'supercharger')}
        status={generationInfo.status}
        statusLabel={generationInfo.label}
        date={formatDate(generation?.last_generated_at)}
        reason={generationInfo.reason}
        onClear={onClearGeneration}
        showClear={canClearGeneration}
        isLoading={isLoading}
      />
      {indexing?.chunks_count > 0 && (
        <p style={{ color: '#757575', fontSize: '12px', margin: '8px 0 0' }}>
          {__('Chunks:', 'supercharger')} {indexing.chunks_count}
        </p>
      )}
    </PanelBody>
  );
};

export default StatusSection;
