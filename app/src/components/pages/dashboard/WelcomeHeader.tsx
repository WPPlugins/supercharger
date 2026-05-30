// Welcome header with personalized greeting and quick action buttons
import { Button } from '@/components/ui/button';
import { CubeIcon, ChartBarIcon, CogIcon, SparklesIcon } from '@heroicons/react/24/outline';
import { __ } from '@wordpress/i18n';

interface WelcomeHeaderProps {
  onNavigate: (page: string) => void;
}

export function WelcomeHeader({ onNavigate }: WelcomeHeaderProps) {
  const today = new Date();
  const dateString = today.toLocaleDateString('en-US', {
    weekday: 'short',
    month: 'long',
    day: 'numeric',
  });

  const hour = today.getHours();
  let greeting: string = __('Good morning', 'supercharger');
  if (hour >= 12 && hour < 17) {
    greeting = __('Good afternoon', 'supercharger');
  } else if (hour >= 17) {
    greeting = __('Good evening', 'supercharger');
  }

  return (
    <div className="mb-8">
      <p className="text-sm text-gray-500 mb-1">{dateString}</p>
      <h1 className="text-3xl font-bold text-gray-900 mb-1">{greeting}</h1>
      <div className="flex flex-col items-start gap-3 md:flex-row md:items-center md:gap-6">
        <p className="text-xl text-gray-900 font-medium">
          {__('How can I help you today?', 'supercharger')}
        </p>
        <div className="flex flex-wrap items-center gap-2">
          <Button
            variant="default"
            size="sm"
            className="bg-gradient-to-r from-purple-500 to-brand-500 hover:from-purple-600 hover:to-brand-600 text-white shadow-md"
            onClick={() => onNavigate('tools')}
          >
            <SparklesIcon className="w-4 h-4 mr-1.5" />
            {__('AI Generate', 'supercharger')}
          </Button>
          <Button variant="outline" size="sm" onClick={() => onNavigate('modules')}>
            <CubeIcon className="w-4 h-4 mr-1.5" />
            {__('Modules', 'supercharger')}
          </Button>
          <Button variant="outline" size="sm" onClick={() => onNavigate('statistics')}>
            <ChartBarIcon className="w-4 h-4 mr-1.5" />
            {__('Statistics', 'supercharger')}
          </Button>
          <Button variant="outline" size="sm" onClick={() => onNavigate('settings')}>
            <CogIcon className="w-4 h-4 mr-1.5" />
            {__('Settings', 'supercharger')}
          </Button>
        </div>
      </div>
    </div>
  );
}
