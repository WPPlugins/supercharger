/**
 * ExclusionSection Component
 *
 * Toggles for excluding post from indexing and generation.
 *
 * @package Supercharger
 */

import { __ } from '@wordpress/i18n';
import { PanelBody, ToggleControl } from '@wordpress/components';

/**
 * ExclusionSection component.
 *
 * @param {Object}   props                   - Component props.
 * @param {Object}   props.excluded          - Exclusion status object.
 * @param {Function} props.onExclusionChange - Function to update exclusion.
 * @param {boolean}  props.isLoading         - Loading state.
 * @return {JSX.Element} Exclusion section panel.
 */
const ExclusionSection = ({ excluded, onExclusionChange, isLoading }) => {
  const isIndexingExcluded = excluded?.indexing || false;
  const isGenerationExcluded = excluded?.generation || false;

  /**
   * Handle indexing toggle change.
   *
   * @param {boolean} value - New value.
   */
  const handleIndexingChange = value => {
    onExclusionChange(value, isGenerationExcluded);
  };

  /**
   * Handle generation toggle change.
   *
   * @param {boolean} value - New value.
   */
  const handleGenerationChange = value => {
    onExclusionChange(isIndexingExcluded, value);
  };

  return (
    <PanelBody title={__('Exclusions', 'supercharger')} initialOpen={false}>
      <div style={{ marginBottom: '12px' }}>
        <ToggleControl
          label={__('Exclude from Indexing', 'supercharger')}
          help={
            isIndexingExcluded
              ? __('This post will not be indexed for AI context.', 'supercharger')
              : __('Post is included in indexing.', 'supercharger')
          }
          checked={isIndexingExcluded}
          onChange={handleIndexingChange}
          disabled={isLoading}
        />
      </div>
      <ToggleControl
        label={__('Exclude from Generation', 'supercharger')}
        help={
          isGenerationExcluded
            ? __('AI content will not be generated for this post.', 'supercharger')
            : __('Post is included in generation.', 'supercharger')
        }
        checked={isGenerationExcluded}
        onChange={handleGenerationChange}
        disabled={isLoading}
      />
    </PanelBody>
  );
};

export default ExclusionSection;
