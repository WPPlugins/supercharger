/**
 * OverrideSection Component
 *
 * Section for managing content overrides per task.
 *
 * @package Supercharger
 */

import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { PanelBody, Spinner, Flex } from '@wordpress/components';
import OverrideItem from './OverrideItem.js';

/**
 * OverrideSection component.
 *
 * @param {Object}   props                  - Component props.
 * @param {Array}    props.overrides        - List of override configurations.
 * @param {Function} props.onSave           - Function to save override.
 * @param {Function} props.onDelete         - Function to delete override.
 * @param {boolean}  props.isLoading        - Loading state.
 * @param {boolean}  props.defaultCollapsed - Default collapsed state.
 * @return {JSX.Element} Override section panel.
 */
const OverrideSection = ({ overrides, onSave, onDelete, isLoading, defaultCollapsed = true }) => {
  const [savingTask, setSavingTask] = useState(null);

  if (!overrides || overrides.length === 0) {
    return null;
  }

  // Count active overrides (where use_override is true).
  const activeOverridesCount = overrides.filter(o => o.use_override).length;

  /**
   * Handle save override.
   *
   * @param {string}  module      - Module slug.
   * @param {string}  taskId      - Task ID.
   * @param {string}  content     - Override content.
   * @param {boolean} useOverride - Use override flag.
   */
  const handleSave = async (module, taskId, content, useOverride) => {
    setSavingTask(`${module}_${taskId}`);
    await onSave(module, taskId, content, useOverride);
    setSavingTask(null);
  };

  /**
   * Handle delete override.
   *
   * @param {string} module - Module slug.
   * @param {string} taskId - Task ID.
   */
  const handleDelete = async (module, taskId) => {
    setSavingTask(`${module}_${taskId}`);
    await onDelete(module, taskId);
    setSavingTask(null);
  };

  // Group overrides by module.
  const groupedOverrides = overrides.reduce((acc, override) => {
    const { module } = override;
    if (!acc[module]) {
      acc[module] = [];
    }
    acc[module].push(override);
    return acc;
  }, {});

  // Build title with optional badge.
  const panelTitle = (
    <span style={{ display: 'flex', alignItems: 'center', gap: '8px' }}>
      {__('Content Overrides', 'supercharger')}
      {activeOverridesCount > 0 && (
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
          {activeOverridesCount}
        </span>
      )}
    </span>
  );

  return (
    <PanelBody title={panelTitle} initialOpen={!defaultCollapsed}>
      {isLoading && !overrides.length ? (
        <Flex justify="center">
          <Spinner />
        </Flex>
      ) : (
        <div className="supercharger-override-section">
          {Object.entries(groupedOverrides).map(([module, tasks]) => (
            <div key={module} className="supercharger-override-module">
              <h4 style={{ margin: '0 0 8px', textTransform: 'capitalize' }}>
                {module.replace('ai-', '').replace(/-/g, ' ')}
              </h4>
              {tasks.map(override => (
                <OverrideItem
                  key={`${override.module}_${override.task_id}`}
                  override={override}
                  onSave={handleSave}
                  onDelete={handleDelete}
                  isSaving={savingTask === `${override.module}_${override.task_id}`}
                />
              ))}
            </div>
          ))}
        </div>
      )}
    </PanelBody>
  );
};

export default OverrideSection;
