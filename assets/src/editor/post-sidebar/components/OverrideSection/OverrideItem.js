/**
 * OverrideItem Component
 *
 * Individual override item with field based on type.
 *
 * @package Supercharger
 */

import { useState, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { ToggleControl, Button, Flex, FlexItem, Spinner } from '@wordpress/components';
import TextOverride from './TextOverride.js';
import RepeaterOverride from './RepeaterOverride.js';

/**
 * OverrideItem component.
 *
 * @param {Object}   props          - Component props.
 * @param {Object}   props.override - Override configuration.
 * @param {Function} props.onSave   - Save callback.
 * @param {Function} props.onDelete - Delete callback.
 * @param {boolean}  props.isSaving - Saving state.
 * @return {JSX.Element} Override item.
 */
const OverrideItem = ({ override, onSave, onDelete, isSaving }) => {
  const {
    module,
    task_id: taskId,
    title,
    field_type: fieldType,
    field_config: fieldConfig,
    content,
    use_override: useOverride,
    ai_content: aiContent,
  } = override;

  const [localContent, setLocalContent] = useState(content || '');
  const [localUseOverride, setLocalUseOverride] = useState(useOverride || false);
  const [isDirty, setIsDirty] = useState(false);
  const [isExpanded, setIsExpanded] = useState(false);

  // Reset local state when override data changes.
  useEffect(() => {
    setLocalContent(content || '');
    setLocalUseOverride(useOverride || false);
    setIsDirty(false);
  }, [content, useOverride]);

  /**
   * Handle content change.
   *
   * @param {string|Array} value - New content value.
   */
  const handleContentChange = value => {
    setLocalContent(value);
    setIsDirty(true);
  };

  /**
   * Handle use override toggle.
   *
   * @param {boolean} value - New value.
   */
  const handleUseOverrideChange = value => {
    setLocalUseOverride(value);
    // Collapse when switching to AI content.
    if (!value) {
      setIsExpanded(false);
    }
    // Immediately save toggle state.
    onSave(module, taskId, localContent, value);
  };

  /**
   * Handle save button click.
   */
  const handleSave = () => {
    onSave(module, taskId, localContent, localUseOverride);
    setIsDirty(false);
  };

  /**
   * Handle delete button click.
   */
  const handleDelete = () => {
    if (window.confirm(__('Delete this override?', 'supercharger'))) {
      onDelete(module, taskId);
    }
  };

  /**
   * Render field based on type.
   *
   * @return {JSX.Element} Field component.
   */
  const renderField = () => {
    switch (fieldType) {
      case 'textarea':
        return (
          <TextOverride
            value={localContent}
            onChange={handleContentChange}
            config={fieldConfig}
            aiContent={aiContent}
            disabled={isSaving}
          />
        );
      case 'repeater':
        return (
          <RepeaterOverride
            value={localContent}
            onChange={handleContentChange}
            config={fieldConfig}
            aiContent={aiContent}
            disabled={isSaving}
          />
        );
      default:
        return (
          <TextOverride
            value={localContent}
            onChange={handleContentChange}
            config={fieldConfig}
            aiContent={aiContent}
            disabled={isSaving}
          />
        );
    }
  };

  return (
    <div
      className="supercharger-override-item"
      style={{
        border: '1px solid #ddd',
        borderRadius: '4px',
        padding: '12px',
        marginBottom: '12px',
        background: localUseOverride ? '#f0f7ff' : '#fff',
      }}
    >
      <Flex justify="space-between" align="center" style={{ marginBottom: '8px' }}>
        <FlexItem>
          <strong>{title}</strong>
        </FlexItem>
        {localUseOverride && (
          <FlexItem>
            <Button variant="link" onClick={() => setIsExpanded(!isExpanded)}>
              {isExpanded ? __('Collapse', 'supercharger') : __('Expand', 'supercharger')}
            </Button>
          </FlexItem>
        )}
      </Flex>

      <ToggleControl
        label={localUseOverride ? __('Using Manual Override', 'supercharger') : __('Using AI Content', 'supercharger')}
        checked={localUseOverride}
        onChange={handleUseOverrideChange}
        disabled={isSaving}
      />

      {localUseOverride && isExpanded && (
        <>
          <div style={{ marginTop: '12px' }}>{renderField()}</div>

          <Flex justify="flex-end" gap={2} style={{ marginTop: '12px' }}>
            {isSaving && <Spinner />}
            {localContent && (
              <Button variant="tertiary" onClick={handleDelete} disabled={isSaving} isDestructive>
                {__('Delete', 'supercharger')}
              </Button>
            )}
            <Button variant="primary" onClick={handleSave} disabled={isSaving || !isDirty}>
              {__('Save', 'supercharger')}
            </Button>
          </Flex>
        </>
      )}
    </div>
  );
};

export default OverrideItem;
