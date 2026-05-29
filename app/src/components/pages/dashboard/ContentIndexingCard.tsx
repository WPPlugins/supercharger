import { Card } from '@/components/ui/card';
import { CircleStackIcon } from '@heroicons/react/24/outline';
import { useGetIndexStatsQuery } from '@/store/api/indexing';
import { Skeleton } from '@/components/ui/skeleton';
import { useNavigate } from 'react-router-dom';
import { __ } from '@wordpress/i18n';

export function ContentIndexingCard() {
  const navigate = useNavigate();
  const { data: stats, isLoading } = useGetIndexStatsQuery();

  if (isLoading) {
    return (
      <Card className="p-4 rounded-lg border border-gray-100">
        <Skeleton className="h-12 w-full" />
      </Card>
    );
  }

  const indexed = stats?.total_indexed || 0;
  const total = stats?.total_indexable || 0;
  const percentage = total > 0 ? Math.round((indexed / total) * 100) : 0;

  // Dynamic color based on percentage
  const getProgressColor = () => {
    if (percentage >= 80) return 'bg-green-500';
    if (percentage >= 50) return 'bg-brand-500';
    return 'bg-red-500';
  };

  return (
    <Card
      className="p-4 rounded-lg border border-gray-100 cursor-pointer transition-transform duration-200 hover:scale-[1.01]"
      onClick={() => navigate('/tools')}
    >
      <div className="flex items-start gap-3">
        <div className={`p-2 rounded-lg bg-brand-50`}>
          <CircleStackIcon className={`w-5 h-5 text-brand-600`} />
        </div>
        <div className="flex-1">
          <div className="flex items-center justify-between mb-1">
            <p className="text-sm text-gray-600">{__('Content Indexing', 'supercharger')}</p>
            <span className="text-xs text-gray-500" title={__('Indexed posts vs Total posts', 'supercharger')}>
              {percentage}%
            </span>
          </div>
          <p className="font-semibold text-gray-900 mb-2">
            {indexed.toLocaleString()} / {total.toLocaleString()}
          </p>
          <div className="w-full bg-gray-200 rounded-full h-1.5">
            <div
              className={`${getProgressColor()} h-1.5 rounded-full transition-all duration-300`}
              style={{ width: `${percentage}%` }}
            />
          </div>
        </div>
      </div>
    </Card>
  );
}
