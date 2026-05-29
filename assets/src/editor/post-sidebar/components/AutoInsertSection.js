/**
 * AutoInsertSection Component
 *
 * Per-post, three-state control over each module's auto-insert.
 *
 * @package Supercharger
 */

import { __ } from '@wordpress/i18n';
import { PanelBody, SelectControl } from '@wordpress/components';

const OPTIONS = [
  { label: __('Inherit module default', 'supercharger'), value: 'inherit' },
  { label: __('Force on for this post', 'supercharger'), value: 'on' },
  { label: __('Off for this post', 'supercharger'), value: 'off' },
];

/**
 * AutoInsertSection component.
 *
 * @param {Object}   props           - Component props.
 * @param {Array}    props.modules   - Auto-insert module descriptors from status.
 * @param {Function} props.onChange  - (slug, value) => void.
 * @param {boolean}  props.isLoading - Loading state.
 * @return {JSX.Element|null} Panel or null when no capable modules.
 */
const AutoInsertSection = ({ modules, onChange, isLoading }) => {
  if (!modules || modules.length === 0) {
    return null;
  }

  const overriddenCount = modules.filter(m => m.override && m.override !== 'inherit').length;

  const helpFor = m => {
    if (m.override === 'inherit') {
      return m.global_enabled
        ? __('Default: auto-inserted.', 'supercharger')
        : __('Default: not auto-inserted.', 'supercharger');
    }
    if (m.override === 'off' && m.has_block) {
      return __('Auto-insert off. Place the block manually to choose position.', 'supercharger');
    }
    if (m.override === 'on') {
      return __('Auto-inserted on this post regardless of the module default.', 'supercharger');
    }
    return '';
  };

  const panelTitle = (
    <span style={{ display: 'flex', alignItems: 'center', gap: '8px' }}>
      {__('Auto-insert', 'supercharger')}
      {overriddenCount > 0 && (
        <span
          style={{
            display: 'inline-flex',
            alignItems: 'center',
            justifyContent: 'center',
            minWidth: '18px',
            height: '18px',
            padding: '0 5px',
            fontSize: '11px',
            fontWeight: '600',
            lineHeight: '1',
            color: '#1e1e1e',
            backgroundColor: '#ddd',
            borderRadius: '9px',
          }}
        >
          {overriddenCount}
        </span>
      )}
    </span>
  );

  return (
    <PanelBody title={panelTitle} initialOpen={false}>
      {modules.map((m, i) => {
        const isLast = i === modules.length - 1;
        return (
          <div
            key={m.slug}
            style={{ marginBottom: isLast ? 0 : '20px' }}
          >
            <SelectControl
              label={m.title}
              help={helpFor(m)}
              value={m.override || 'inherit'}
              options={OPTIONS}
              onChange={value => onChange(m.slug, value)}
              disabled={isLoading}
              __nextHasNoMarginBottom
            />
          </div>
        );
      })}
    </PanelBody>
  );
};

export default AutoInsertSection;
