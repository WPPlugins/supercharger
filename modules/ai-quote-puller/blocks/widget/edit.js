/**
 * AI Quote Puller Block - Edit Component
 *
 * @package Supercharger
 */

import { __ } from '@wordpress/i18n';
import { useBlockProps } from '@wordpress/block-editor';
import { Placeholder } from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';
import { useSelect } from '@wordpress/data';
import { useState, useEffect } from '@wordpress/element';

/**
 * Block name for registration
 */
export const name = 'supercharger/ai-quote-puller';

/**
 * Block settings
 */
export const settings = {
  edit: Edit,
  save: () => null,
};

/**
 * Edit component
 *
 * @param {Object} props Block props.
 * @return {JSX.Element} Block edit component.
 */
function Edit({ attributes, context }) {
  const blockProps = useBlockProps();

  // State to force ServerSideRender refresh.
  const [refreshKey, setRefreshKey] = useState(0);

  const postId =
    context.postId ||
    useSelect(select => {
      return select('core/editor')?.getCurrentPostId();
    }, []);

  // Listen for content updates from sidebar.
  useEffect(() => {
    const handleContentUpdate = event => {
      const { postId: eventPostId, module } = event.detail || {};
      if (eventPostId === postId || module === 'ai-quote-puller' || !module) {
        setRefreshKey(prev => prev + 1);
      }
    };

    window.addEventListener('supercharger-content-updated', handleContentUpdate);
    return () => {
      window.removeEventListener('supercharger-content-updated', handleContentUpdate);
    };
  }, [postId]);

  const isModuleEnabled = window.superchargerBlocks?.modules?.['ai-quote-puller']?.enabled ?? true;

  if (!isModuleEnabled) {
    return (
      <div {...blockProps}>
        <Placeholder icon="format-quote" label={__('AI Quote Puller', 'supercharger')}>
          <p>{__('This module is currently disabled. Enable it in Supercharger settings.', 'supercharger')}</p>
        </Placeholder>
      </div>
    );
  }

  return (
    <>
      <div {...blockProps}>
        <ServerSideRender
          key={refreshKey}
          block="supercharger/ai-quote-puller"
          attributes={attributes}
          urlQueryArgs={{ post_id: postId }}
          EmptyResponsePlaceholder={() => (
            <Placeholder icon="format-quote" label={__('AI Quote Puller', 'supercharger')}>
              <p>{__('No pull quote available for this post yet.', 'supercharger')}</p>
            </Placeholder>
          )}
        />
      </div>
    </>
  );
}
