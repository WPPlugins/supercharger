// Shows missing API key notice
import { ExclamationTriangleIcon } from '@heroicons/react/24/outline';
import { Button } from '@/components/ui/button';
import { __ } from '@wordpress/i18n';

interface StatusNoticeProps {
	hasApiKey: boolean;
	onNavigate?: (page: string) => void;
}

export function StatusNotice({ hasApiKey, onNavigate }: StatusNoticeProps) {
	if (hasApiKey) return null;
	return (
		<div className='mb-6 p-4 bg-amber-50 border border-amber-200 rounded-lg flex items-center gap-3'>
			<ExclamationTriangleIcon className='w-5 h-5 text-amber-600' />
			<div className='flex-1'>
				<p className='text-amber-800 font-medium'>{__('OpenAI API Key Required', 'supercharger')}</p>
				<p className='text-amber-700 text-sm'>
					{__('Please configure your OpenAI API key in Settings to enable AI features.', 'supercharger')}
				</p>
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
