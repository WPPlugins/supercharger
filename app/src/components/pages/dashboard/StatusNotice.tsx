// Shows missing API key notice (provider-aware)
import { ExclamationTriangleIcon } from '@heroicons/react/24/outline';
import { Button } from '@/components/ui/button';
import { __, sprintf } from '@wordpress/i18n';

interface StatusNoticeProps {
	providerStatus?: 'connected' | 'not_configured' | 'error';
	providerName?: string;
	embeddingStatus?: 'connected' | 'not_configured' | 'error';
	onNavigate?: (page: string) => void;
}

export function StatusNotice({ providerStatus, providerName = 'OpenAI', embeddingStatus, onNavigate }: StatusNoticeProps) {
	const needsProvider = providerStatus !== undefined && providerStatus !== 'connected';
	const needsEmbedding = embeddingStatus !== undefined && embeddingStatus !== 'connected';

	if (!needsProvider && !needsEmbedding) return null;

	return (
		<div className='mb-6 p-4 bg-amber-50 border border-amber-200 rounded-lg flex items-center gap-3'>
			<ExclamationTriangleIcon className='w-5 h-5 text-amber-600' />
			<div className='flex-1'>
				{needsProvider && (
					<>
						<p className='text-amber-800 font-medium'>
							{sprintf(__('%s API Key Required', 'supercharger'), providerName)}
						</p>
						<p className='text-amber-700 text-sm'>
							{sprintf(__('Configure your %s API key in Settings to enable AI generation.', 'supercharger'), providerName)}
						</p>
					</>
				)}
				{needsEmbedding && (
					<p className='text-amber-700 text-sm'>
						{__('An OpenAI API key is also required for semantic indexing (embeddings).', 'supercharger')}
					</p>
				)}
			</div>
			<Button
				variant='outline'
				size='sm'
				onClick={() => onNavigate?.('settings')}
			>
				{__('Go to Settings', 'supercharger')}
			</Button>
		</div>
	);
}
