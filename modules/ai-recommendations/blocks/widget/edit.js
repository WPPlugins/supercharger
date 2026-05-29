/**
 * AI Recommendations Block - Edit Component
 *
 * @package Supercharger
 */

import { __ } from '@wordpress/i18n';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { PanelBody, TextControl, RangeControl, SelectControl, Placeholder } from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';
import { useSelect } from '@wordpress/data';
import { useState, useEffect } from '@wordpress/element';

/**
 * Block name for registration
 */
export const name = 'supercharger/ai-recommendations';

/**
 * Block settings
 */
export const settings = {
  edit: Edit,
  save: () => null, // Dynamic block - rendered on server
};

/**
 * Edit component
 *
 * @param {Object} props Block props.
 * @return {JSX.Element} Block edit component.
 */
function Edit({ attributes, setAttributes, context }) {
  const { widgetTitle, limit, layout } = attributes;
  const blockProps = useBlockProps();

  // State to force ServerSideRender refresh.
  const [refreshKey, setRefreshKey] = useState(0);

  // Get post ID from context or current post
  const postId =
    context.postId ||
    useSelect(select => {
      return select('core/editor')?.getCurrentPostId();
    }, []);

  // Listen for content updates from sidebar.
  useEffect(() => {
    const handleContentUpdate = event => {
      const { postId: eventPostId, module } = event.detail || {};
      if (eventPostId === postId || module === 'ai-recommendations' || !module) {
        setRefreshKey(prev => prev + 1);
      }
    };

    window.addEventListener('supercharger-content-updated', handleContentUpdate);
    return () => {
      window.removeEventListener('supercharger-content-updated', handleContentUpdate);
    };
  }, [postId]);

  // Check if module is enabled
  const isModuleEnabled = window.superchargerBlocks?.modules?.['ai-recommendations']?.enabled ?? true;

  if (!isModuleEnabled) {
    return (
      <div {...blockProps}>
        <Placeholder icon="star-filled" label={__('AI Recommendations', 'supercharger')}>
          <p>{__('This module is currently disabled. Enable it in Supercharger settings.', 'supercharger')}</p>
        </Placeholder>
      </div>
    );
  }

  return (
    <>
      <InspectorControls>
        <PanelBody title={__('Settings', 'supercharger')}>
          <TextControl
            label={__('Widget Title', 'supercharger')}
            help={__('Leave empty to use global setting.', 'supercharger')}
            value={widgetTitle}
            onChange={value => setAttributes({ widgetTitle: value })}
            placeholder={__('Related Posts', 'supercharger')}
          />
          <RangeControl
            label={__('Number of Recommendations', 'supercharger')}
            help={__('Set to 0 to use global setting.', 'supercharger')}
            value={limit}
            onChange={value => setAttributes({ limit: value })}
            min={0}
            max={20}
          />
          <SelectControl
            label={__('Layout', 'supercharger')}
            help={__('Leave empty to use global setting.', 'supercharger')}
            value={layout}
            onChange={value => setAttributes({ layout: value })}
            options={[
              { label: __('Use Global Setting', 'supercharger'), value: '' },
              { label: __('List', 'supercharger'), value: 'list' },
              { label: __('Grid', 'supercharger'), value: 'grid' },
            ]}
          />
        </PanelBody>
      </InspectorControls>

      <div {...blockProps}>
        <ServerSideRender
          key={refreshKey}
          block="supercharger/ai-recommendations"
          attributes={attributes}
          urlQueryArgs={{ post_id: postId }}
          EmptyResponsePlaceholder={() => (
            <Placeholder icon="star-filled" label={__('AI Recommendations', 'supercharger')}>
              <p>{__('No recommendations available for this post yet.', 'supercharger')}</p>
            </Placeholder>
          )}
        />
      </div>
    </>
  );
}
