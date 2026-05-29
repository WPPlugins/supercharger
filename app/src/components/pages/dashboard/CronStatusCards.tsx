import { Card } from '@/components/ui/card';
import { ClockIcon } from '@heroicons/react/24/outline';
import { useGetIndexingCronStatusQuery } from '@/store/api/indexing';
import { useGetGenerationCronStatusQuery } from '@/store/api/contentGeneration';
import { Skeleton } from '@/components/ui/skeleton';
import { useNavigate } from 'react-router-dom';
import { __ } from '@wordpress/i18n';

interface CronCardProps {
  title: string;
  type: 'indexing' | 'generation';
}

function CronCard({ title, type }: CronCardProps) {
  const navigate = useNavigate();
  const indexingCronQuery = useGetIndexingCronStatusQuery(undefined, {
    skip: type !== 'indexing',
    pollingInterval: 60000,
  });
  const generationCronQuery = useGetGenerationCronStatusQuery(undefined, {
    skip: type !== 'generation',
    pollingInterval: 60000,
  });

  const { data: cronStatus, isLoading } = type === 'indexing' ? indexingCronQuery : generationCronQuery;

  if (isLoading) {
    return (
      <Card className="p-4 rounded-lg border border-gray-100">
        <Skeleton className="h-10 w-full" />
      </Card>
    );
  }

  const isActive = cronStatus?.active || false;
  const nextRun = cronStatus?.next_run || null;
  const timeUntil = cronStatus?.time_until || null;

  // Navigate to activity if active, otherwise to settings to enable cron
  const handleClick = () => {
    if (isActive) {
      navigate('/tools?tab=activity');
    } else {
      navigate('/settings?tab=content_indexing');
    }
  };

  return (
    <Card
      className="p-4 rounded-lg border border-gray-100 cursor-pointer transition-transform duration-200 hover:scale-[1.01]"
      onClick={handleClick}
    >
      <div className="flex items-start gap-3">
        <div
          className={`p-2 rounded-lg ${isActive ? (type === 'indexing' ? 'bg-brand-50' : 'bg-brand-50') : 'bg-gray-100'}`}
        >
          <ClockIcon
            className={`w-5 h-5 ${
              isActive ? (type === 'indexing' ? 'text-brand-600' : 'text-brand-600') : 'text-gray-600'
            }`}
          />
        </div>
        <div className="flex-1">
          <p className="text-sm font-medium text-gray-900 mb-1">{title}</p>
          <div className="flex items-center gap-2">
            <span
              className={`inline-flex items-center px-2 py-0.5 rounded text-xs font-medium ${
                isActive ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800'
              }`}
            >
              {isActive ? __('Active', 'supercharger') : __('Inactive', 'supercharger')}
            </span>
            {isActive && nextRun && (
              <span className="text-xs text-gray-600">
                <span className="font-medium">{__('Next Run:', 'supercharger')}</span>{' '}
                {timeUntil ? `in ${timeUntil}` : nextRun}
              </span>
            )}
          </div>
        </div>
      </div>
    </Card>
  );
}

export function CronStatusCards() {
  return (
    <>
      <CronCard title={__('Indexing Cron', 'supercharger')} type="indexing" />
      <CronCard title={__('Generation Cron', 'supercharger')} type="generation" />
    </>
  );
}
