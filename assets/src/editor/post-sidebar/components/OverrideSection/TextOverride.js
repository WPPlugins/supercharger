/**
 * TextOverride Component
 *
 * Textarea field for text-based overrides.
 *
 * @package Supercharger
 */

import { __ } from '@wordpress/i18n';
import { TextareaControl, Button, Flex, FlexItem } from '@wordpress/components';

/**
 * TextOverride component.
 *
 * @param {Object}   props           - Component props.
 * @param {string}   props.value     - Current value.
 * @param {Function} props.onChange  - Change callback.
 * @param {Object}   props.config    - Field configuration.
 * @param {string}   props.aiContent - AI-generated content for reference.
 * @param {boolean}  props.disabled  - Disabled state.
 * @return {JSX.Element} Text override field.
 */
const TextOverride = ({ value, onChange, config, aiContent, disabled }) => {
  const { rows = 4, placeholder = '' } = config || {};

  /**
   * Copy AI content to override field.
   */
  const handleCopyAiContent = () => {
    if (aiContent) {
      onChange(aiContent);
    }
  };

  return (
    <div className="supercharger-text-override">
      <TextareaControl
        label={__('Override Content', 'supercharger')}
        value={value || ''}
        onChange={onChange}
        rows={rows}
        placeholder={placeholder}
        disabled={disabled}
      />

      {aiContent && (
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
          <p
            style={{
              margin: 0,
              fontSize: '12px',
              color: '#757575',
              whiteSpace: 'pre-wrap',
            }}
          >
            {aiContent}
          </p>
        </div>
      )}
    </div>
  );
};

export default TextOverride;
