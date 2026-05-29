/**
 * RepeaterOverride Component
 *
 * Repeater field for list-based overrides (quotes, questions, key moments, etc.).
 *
 * @package Supercharger
 */

import { __ } from '@wordpress/i18n';
import { TextControl, TextareaControl, Button, Flex, FlexItem } from '@wordpress/components';

/**
 * Parse content to array.
 *
 * @param {string|Array} content - Content to parse.
 * @return {Array} Parsed array.
 */
const parseContent = content => {
  if (Array.isArray(content)) {
    return content;
  }
  if (typeof content === 'string' && content) {
    try {
      const parsed = JSON.parse(content);
      return Array.isArray(parsed) ? parsed : [];
    } catch {
      // If not JSON, split by newlines.
      return content.split('\n').filter(line => line.trim());
    }
  }
  return [];
};

/**
 * Check if item is a structured object (key moments, questions).
 *
 * @param {*} item - Item to check.
 * @return {boolean} True if structured object.
 */
const isStructuredItem = item => {
  return item && typeof item === 'object' && !Array.isArray(item);
};

/**
 * Get item display text.
 *
 * @param {*} item - Item to display.
 * @return {string} Display text.
 */
const getItemDisplayText = item => {
  if (!item) return '';
  if (typeof item === 'string') return item;
  if (isStructuredItem(item)) {
    // Handle key moments: {title, description}
    if (item.title && item.description) {
      return `${item.title}: ${item.description}`;
    }
    // Handle questions: {question, answer}
    if (item.question && item.answer) {
      return `Q: ${item.question}\nA: ${item.answer}`;
    }
    // Handle any other object - return first value
    const values = Object.values(item).filter(v => typeof v === 'string');
    return values.join(' - ');
  }
  return String(item);
};

/**
 * Get structured item schema based on item structure.
 *
 * @param {Array} items - Array of items to analyze.
 * @return {Object|null} Schema with field keys, or null for simple strings.
 */
const getItemSchema = items => {
  const sample = items.find(item => isStructuredItem(item));
  if (!sample) return null;

  // Detect schema from first structured item
  if ('title' in sample && 'description' in sample) {
    return {
      type: 'key_moments',
      fields: [
        { key: 'title', label: __('Title', 'supercharger'), type: 'text' },
        { key: 'description', label: __('Description', 'supercharger'), type: 'textarea' },
      ],
    };
  }
  if ('question' in sample && 'answer' in sample) {
    return {
      type: 'questions',
      fields: [
        { key: 'question', label: __('Question', 'supercharger'), type: 'text' },
        { key: 'answer', label: __('Answer', 'supercharger'), type: 'textarea' },
      ],
    };
  }

  // Generic object schema
  return {
    type: 'generic',
    fields: Object.keys(sample).map(key => ({
      key,
      label: key.charAt(0).toUpperCase() + key.slice(1),
      type: 'text',
    })),
  };
};

/**
 * Create empty item based on schema.
 *
 * @param {Object|null} schema - Item schema.
 * @return {*} Empty item.
 */
const createEmptyItem = schema => {
  if (!schema) return '';
  const item = {};
  schema.fields.forEach(field => {
    item[field.key] = '';
  });
  return item;
};

/**
 * RepeaterOverride component.
 *
 * @param {Object}   props           - Component props.
 * @param {string}   props.value     - Current value (JSON string or array).
 * @param {Function} props.onChange  - Change callback.
 * @param {Object}   props.config    - Field configuration.
 * @param {string}   props.aiContent - AI-generated content for reference.
 * @param {boolean}  props.disabled  - Disabled state.
 * @return {JSX.Element} Repeater override field.
 */
const RepeaterOverride = ({ value, onChange, config, aiContent, disabled }) => {
  const { max_items: maxItems = 10, schema: configSchema } = config || {};

  const items = parseContent(value);
  const aiItems = parseContent(aiContent);

  // Use schema from config if provided, otherwise detect from items or AI items
  const schema = configSchema || getItemSchema(items) || getItemSchema(aiItems);

  /**
   * Update items and trigger onChange.
   *
   * @param {Array} newItems - Updated items array.
   */
  const updateItems = newItems => {
    onChange(JSON.stringify(newItems));
  };

  /**
   * Handle simple item change (for string items).
   *
   * @param {number} index - Item index.
   * @param {string} newValue - New item value.
   */
  const handleSimpleItemChange = (index, newValue) => {
    const newItems = [...items];
    newItems[index] = newValue;
    updateItems(newItems);
  };

  /**
   * Handle structured item field change.
   *
   * @param {number} index - Item index.
   * @param {string} fieldKey - Field key.
   * @param {string} newValue - New field value.
   */
  const handleFieldChange = (index, fieldKey, newValue) => {
    const newItems = [...items];
    if (isStructuredItem(newItems[index])) {
      newItems[index] = { ...newItems[index], [fieldKey]: newValue };
    } else {
      // Convert string to structured item if needed
      newItems[index] = { [fieldKey]: newValue };
    }
    updateItems(newItems);
  };

  /**
   * Add new item.
   */
  const handleAddItem = () => {
    if (items.length < maxItems) {
      updateItems([...items, createEmptyItem(schema)]);
    }
  };

  /**
   * Remove item.
   *
   * @param {number} index - Item index.
   */
  const handleRemoveItem = index => {
    const newItems = items.filter((_, i) => i !== index);
    updateItems(newItems);
  };

  /**
   * Move item up.
   *
   * @param {number} index - Item index.
   */
  const handleMoveUp = index => {
    if (index === 0) return;
    const newItems = [...items];
    [newItems[index - 1], newItems[index]] = [newItems[index], newItems[index - 1]];
    updateItems(newItems);
  };

  /**
   * Move item down.
   *
   * @param {number} index - Item index.
   */
  const handleMoveDown = index => {
    if (index === items.length - 1) return;
    const newItems = [...items];
    [newItems[index], newItems[index + 1]] = [newItems[index + 1], newItems[index]];
    updateItems(newItems);
  };

  /**
   * Copy AI items to override.
   */
  const handleCopyAiContent = () => {
    if (aiItems.length > 0) {
      updateItems(aiItems);
    }
  };

  /**
   * Render simple item (string).
   *
   * @param {string} item  - Item value.
   * @param {number} index - Item index.
   * @return {JSX.Element} Item field.
   */
  const renderSimpleItem = (item, index) => {
    const itemType = config?.item_type || 'text';
    const FieldComponent = itemType === 'textarea' ? TextareaControl : TextControl;

    return (
      <div style={{ flex: 1 }}>
        <FieldComponent
          value={typeof item === 'string' ? item : getItemDisplayText(item)}
          onChange={newValue => handleSimpleItemChange(index, newValue)}
          disabled={disabled}
          rows={itemType === 'textarea' ? 2 : undefined}
        />
      </div>
    );
  };

  /**
   * Render structured item (object with fields).
   *
   * @param {Object} item  - Item object.
   * @param {number} index - Item index.
   * @return {JSX.Element} Item fields.
   */
  const renderStructuredItem = (item, index) => {
    if (!schema) return renderSimpleItem(item, index);

    return (
      <div style={{ flex: 1 }}>
        {schema.fields.map((field, fieldIndex) => {
          // First field: 2 rows, other fields: 4 rows
          const rows = fieldIndex === 0 ? 2 : 4;
          return (
            <TextareaControl
              key={field.key}
              label={field.label}
              value={item?.[field.key] || ''}
              onChange={newValue => handleFieldChange(index, field.key, newValue)}
              disabled={disabled}
              rows={rows}
              style={{ marginBottom: '8px' }}
            />
          );
        })}
      </div>
    );
  };

  /**
   * Render single item.
   *
   * @param {*}      item  - Item value.
   * @param {number} index - Item index.
   * @return {JSX.Element} Item field.
   */
  const renderItem = (item, index) => {
    const isStructured = isStructuredItem(item) || schema;

    return (
      <div
        key={index}
        style={{
          marginBottom: '12px',
          padding: '12px',
          background: '#f9f9f9',
          borderRadius: '4px',
          border: '1px solid #e0e0e0',
        }}
      >
        {/* Header row with number and action buttons */}
        <div
          style={{
            display: 'flex',
            justifyContent: 'space-between',
            alignItems: 'center',
            marginBottom: '8px',
          }}
        >
          <span
            style={{
              fontWeight: 'bold',
              color: '#757575',
              fontSize: '13px',
            }}
          >
            {index + 1}.
          </span>
          <div style={{ display: 'flex', gap: '2px' }}>
            <Button
              icon="arrow-up"
              onClick={() => handleMoveUp(index)}
              disabled={disabled || index === 0}
              size="small"
              label={__('Move up', 'supercharger')}
            />
            <Button
              icon="arrow-down"
              onClick={() => handleMoveDown(index)}
              disabled={disabled || index === items.length - 1}
              size="small"
              label={__('Move down', 'supercharger')}
            />
            <Button
              icon="trash"
              onClick={() => handleRemoveItem(index)}
              disabled={disabled}
              size="small"
              isDestructive
              label={__('Remove', 'supercharger')}
            />
          </div>
        </div>
        {/* Content fields */}
        {isStructured ? renderStructuredItem(item, index) : renderSimpleItem(item, index)}
      </div>
    );
  };

  /**
   * Render AI item display.
   *
   * @param {*}      item  - Item value.
   * @param {number} index - Item index.
   * @return {JSX.Element} AI item display.
   */
  const renderAiItem = (item, index) => {
    const displayText = getItemDisplayText(item);
    return (
      <li key={index} style={{ marginBottom: '4px', whiteSpace: 'pre-line' }}>
        {displayText}
      </li>
    );
  };

  return (
    <div className="supercharger-repeater-override">
      <div style={{ marginBottom: '12px' }}>{items.map((item, index) => renderItem(item, index))}</div>

      <Button
        variant="secondary"
        onClick={handleAddItem}
        disabled={disabled || items.length >= maxItems}
        style={{ marginBottom: '12px' }}
      >
        {__('Add Item', 'supercharger')}
      </Button>

      {aiItems.length > 0 && (
        <div
          style={{
            marginTop: '8px',
            padding: '8px',
            background: '#f6f7f7',
            borderRadius: '4px',
          }}
        >
          <Flex justify="space-between" align="center" style={{ marginBottom: '4px' }}>
            <FlexItem>
              <strong style={{ fontSize: '12px' }}>{__('AI Generated:', 'supercharger')}</strong>
            </FlexItem>
            <FlexItem>
              <Button variant="link" onClick={handleCopyAiContent} disabled={disabled} style={{ fontSize: '12px' }}>
                {__('Copy to Override', 'supercharger')}
              </Button>
            </FlexItem>
          </Flex>
          <ol
            style={{
              margin: 0,
              paddingLeft: '20px',
              fontSize: '12px',
              color: '#757575',
            }}
          >
            {aiItems.map((item, index) => renderAiItem(item, index))}
          </ol>
        </div>
      )}
    </div>
  );
};

export default RepeaterOverride;
