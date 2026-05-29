import { Card } from '@/components/ui/card';
import { SparklesIcon } from '@heroicons/react/24/outline';
import { useGetGenerationStatsQuery } from '@/store/api/contentGeneration';
import { Skeleton } from '@/components/ui/skeleton';
import { useNavigate } from 'react-router-dom';
import { __ } from '@wordpress/i18n';

export function ContentGenerationCard() {
  const navigate = useNavigate();
  const { data: stats, isLoading } = useGetGenerationStatsQuery();

  if (isLoading) {
    return (
      <Card className="p-4 rounded-lg border border-gray-100">
        <Skeleton className="h-12 w-full" />
      </Card>
    );
  }

  // Calculate totals based on actual tasks
  const totalTasks = Object.values(stats?.modules || {}).reduce(
    (total, module) => total + Object.keys(module.tasks).length,
    0
  );
  const totalPosts = stats?.total_posts || 0;
  const totalRecords = totalTasks * totalPosts;
  const generatedRecords = Object.values(stats?.modules || {}).reduce(
    (total, module) =>
      total + Object.values(module.tasks).reduce((taskTotal, task) => taskTotal + task.generated_count, 0),
    0
  );
  const percentage = totalRecords > 0 ? Math.round((generatedRecords / totalRecords) * 100) : 0;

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
          <SparklesIcon className={`w-5 h-5 text-brand-600`} />
        </div>
        <div className="flex-1">
          <div className="flex items-center justify-between mb-1">
            <p className="text-sm text-gray-600">{__('Content Generation', 'supercharger')}</p>
            <span className="text-xs text-gray-500" title={__('Generated content records vs Total generation tasks', 'supercharger')}>
              {percentage}%
            </span>
          </div>
          <p className="font-semibold text-gray-900 mb-2">
            {generatedRecords.toLocaleString()} / {totalRecords.toLocaleString()}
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
