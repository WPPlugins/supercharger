// Privacy settings tab - handled separately from dynamic system
import { SettingsState } from '@/types/settings';
import { __ } from '@wordpress/i18n';

interface PrivacyTabProps {
  settings: SettingsState;
  setSettings: (updater: (prev: SettingsState) => SettingsState) => void;
}

export function PrivacyTab({}: PrivacyTabProps) {
  return (
    <div className="space-y-6">
      <div className="bg-brand-50 border border-brand-200 rounded-lg p-4">
        <h4 className="text-sm font-medium text-brand-900 mb-2">{__('Data Processing', 'supercharger')}</h4>
        <p className="text-sm text-brand-700">
          {__('All AI processing uses your own provider API key (OpenAI, Anthropic, DeepSeek, or OpenRouter). Content is sent only to the AI provider you select; embeddings always use OpenAI. Embeddings are stored locally in your WordPress database.', 'supercharger')}
        </p>
      </div>

      <div className="bg-amber-50 border border-amber-200 rounded-lg p-4">
        <h4 className="text-sm font-medium text-amber-900 mb-2">{__('Data Retention', 'supercharger')}</h4>
        <p className="text-sm text-amber-700">
          {__('AI-generated recommendations and search results may be cached to improve performance. Cache expiration can be configured in Settings.', 'supercharger')}
        </p>
      </div>
    </div>
  );
}
