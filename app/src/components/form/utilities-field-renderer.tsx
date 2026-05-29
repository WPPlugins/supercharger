import { FieldConfig } from '@/types/forms';
import { IndexingSection } from '@/components/pages/tools/IndexingSection';
import { ContentGenerationSection } from '@/components/pages/tools/ContentGenerationSection';
import { __ } from '@wordpress/i18n';

interface UtilitiesFieldRendererProps {
  config: FieldConfig;
  moduleSlug?: string;
}

export function UtilitiesFieldRenderer({ config, moduleSlug }: UtilitiesFieldRendererProps) {
  const utilities = config.utilities_config || [];

  if (utilities.length === 0) {
    return (
      <div className="p-4 bg-gray-50 border rounded-md">
        <p className="text-sm text-muted-foreground">{__('No utilities configured.', 'supercharger')}</p>
      </div>
    );
  }

  return (
    <div className="space-y-6 mb-2">
      {utilities.includes('indexing') && <IndexingSection />}

      {utilities.includes('generation') && moduleSlug && <ContentGenerationSection moduleSlug={moduleSlug} />}
    </div>
  );
}
