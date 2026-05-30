// Performance metrics grid - shows favorite modules with stats
import { Card } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { Tooltip, TooltipTrigger, TooltipContent } from '@/components/ui/tooltip';
import { TrendIndicator } from '@/components/ui/trend-indicator';
import { EyeIcon, CursorArrowRaysIcon, ChartBarIcon, LockClosedIcon, ClockIcon } from '@heroicons/react/24/outline';
import { UsersIcon } from '@heroicons/react/24/solid';
import {
  useGetDashboardDataQuery,
  type Period,
  type DashboardCard,
  type StatChange,
  type MetricDefinitions,
} from '@/store/api/stats';
import { useGetConfigQuery } from '@/store/api/config';
import { isFeatureLocked } from '@/lib/license';
import { cn } from '@/lib/utils';
import { __ } from '@wordpress/i18n';

interface PerformanceMetricsProps {
  period: Period;
  onPeriodChange: (period: Period) => void;
}

export function PerformanceMetrics({ period, onPeriodChange }: PerformanceMetricsProps) {
  const periodOptions = [
    { value: 'today' as Period, label: __('Today', 'supercharger') },
    { value: '7d' as Period, label: __('7 Days', 'supercharger') },
    { value: '30d' as Period, label: __('30 Days', 'supercharger') },
    { value: 'all' as Period, label: __('All Time', 'supercharger') },
  ];
  const { data, isLoading, error } = useGetDashboardDataQuery(period);
  const { data: config } = useGetConfigQuery();
  const currentLicense = config?.license || 'free';

  if (error) {
    return (
      <Card className="p-6 rounded-lg border border-gray-100">
        <h3 className="text-lg font-semibold mb-4">{__('Module Performance', 'supercharger')}</h3>
        <p className="text-gray-500">{__('Failed to load performance metrics.', 'supercharger')}</p>
      </Card>
    );
  }

  return (
    <Card className="p-6 rounded-lg border border-gray-100">
      <div className="flex flex-col items-start gap-3 mb-6 sm:flex-row sm:items-center sm:justify-between">
        <h3 className="text-lg font-semibold">{__('Module Performance', 'supercharger')}</h3>
        <div className="flex flex-wrap items-center gap-2">
          {periodOptions.map(option => (
            <button
              key={option.value}
              onClick={() => onPeriodChange(option.value)}
              className={cn(
                'px-3 py-1 text-sm rounded-md transition-colors',
                period === option.value ? 'bg-gray-200 text-gray-600' : 'text-gray-600 hover:bg-gray-100'
              )}
            >
              {option.label}
            </button>
          ))}
        </div>
      </div>

      {isLoading ? (
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
          {[...Array(6)].map((_, i) => (
            <Skeleton key={i} className="h-32 rounded-lg" />
          ))}
        </div>
      ) : (
        <>
          {/* Overall stats */}
          {data?.overall && (
            <div className="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6 p-4 bg-gray-50 rounded-lg">
              <OverallStatItem
                label={__('Total Impressions', 'supercharger')}
                value={data.overall.impressions.toLocaleString()}
                change={data.changes?.impressions}
                icon={EyeIcon}
                metricKey="impressions"
                definitions={data.metric_definitions}
              />
              <OverallStatItem
                label={__('Unique Visitors', 'supercharger')}
                value={data.overall.unique_visitors.toLocaleString()}
                change={data.changes?.unique_visitors}
                icon={UsersIcon}
                metricKey="unique_visitors"
                definitions={data.metric_definitions}
              />
              <OverallStatItem
                label={__('Total Clicks', 'supercharger')}
                value={data.overall.clicks.toLocaleString()}
                change={data.changes?.clicks}
                icon={CursorArrowRaysIcon}
                metricKey="clicks"
                definitions={data.metric_definitions}
              />
              <OverallStatItem
                label={__('Read Time', 'supercharger')}
                value={formatReadTime(data.overall.total_read_time)}
                change={data.changes?.total_read_time}
                icon={ClockIcon}
                metricKey="total_read_time"
                definitions={data.metric_definitions}
              />
            </div>
          )}

          {/* Module cards - show cards if available (default 3+3 or user favorites) */}
          {data?.cards && data.cards.length > 0 && (
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              {data.cards.filter(card => card.enabled).length > 0 ? (
                data.cards
                  .filter(card => card.enabled)
                  .map(card => <ModuleMetricCard key={card.slug} card={card} currentLicense={currentLicense} />)
              ) : (
                <div className="col-span-full text-center py-8 text-gray-500">
                  <ChartBarIcon className="w-12 h-12 mx-auto mb-2 text-gray-300" />
                  <p>{__('No module data available yet.', 'supercharger')}</p>
                  <p className="text-sm">{__('Stats will appear once modules receive traffic.', 'supercharger')}</p>
                </div>
              )}
            </div>
          )}
        </>
      )}
    </Card>
  );
}

interface ModuleMetricCardProps {
  card: DashboardCard;
  currentLicense: string;
}

function ModuleMetricCard({ card, currentLicense }: ModuleMetricCardProps) {
  const isLocked = isFeatureLocked(card.license, currentLicense);

  // Determine what metrics to show based on tracked_metrics.
  const tracksClicks = card.tracked_metrics?.clicks ?? true;
  const tracksReadTime = card.tracked_metrics?.read_time ?? false;

  return (
    <div
      className={cn(
        'rounded-lg border p-4 transition-colors relative',
        isLocked ? 'bg-gray-50 border-gray-200 opacity-60' : 'bg-white border-gray-200 hover:border-gray-300'
      )}
    >
      {isLocked && (
        <Tooltip>
          <TooltipTrigger asChild>
            <div className="absolute top-3 right-3">
              <LockClosedIcon className="w-4 h-4 text-gray-400" />
            </div>
          </TooltipTrigger>
          <TooltipContent>{__('PRO feature', 'supercharger')}</TooltipContent>
        </Tooltip>
      )}
      <div className="flex items-center gap-2 mb-3">
        {card.icon && (
          <span
            className={cn('inline-block w-5 h-5 [&>svg]:w-5 [&>svg]:h-5', isLocked ? 'text-gray-400' : 'text-gray-600')}
            aria-hidden
            dangerouslySetInnerHTML={{ __html: card.icon }}
          />
        )}
        <div>
          <h4 className={cn('font-medium text-sm', isLocked ? 'text-gray-500' : 'text-gray-900')}>{card.title}</h4>
          {!card.enabled && <span className="text-xs text-amber-600">{__('Disabled', 'supercharger')}</span>}
        </div>
      </div>

      <div className="grid grid-cols-3 gap-2">
        <div>
          <div className={cn('flex items-center gap-1 mb-1', isLocked ? 'text-gray-400' : 'text-gray-500')}>
            <span className="text-xs">{__('Views', 'supercharger')}</span>
          </div>
          <p className={cn('font-semibold', isLocked ? 'text-gray-400' : 'text-gray-900')}>
            {isLocked ? '–' : card.impressions.toLocaleString()}
          </p>
        </div>
        {tracksClicks ? (
          <>
            <div>
              <div className={cn('flex items-center gap-1 mb-1', isLocked ? 'text-gray-400' : 'text-gray-500')}>
                <span className="text-xs">{__('Clicks', 'supercharger')}</span>
              </div>
              <p className={cn('font-semibold', isLocked ? 'text-gray-400' : 'text-gray-900')}>
                {isLocked ? '–' : (card.clicks ?? 0).toLocaleString()}
              </p>
            </div>
            <div>
              <div className={cn('flex items-center gap-1 mb-1', isLocked ? 'text-gray-400' : 'text-gray-500')}>
                <span className="text-xs">{__('CTR', 'supercharger')}</span>
              </div>
              <p className={cn('font-semibold', isLocked ? 'text-gray-400' : 'text-gray-900')}>
                {isLocked ? '–' : `${card.ctr ?? 0}%`}
              </p>
            </div>
          </>
        ) : tracksReadTime ? (
          <>
            <div>
              <div className={cn('flex items-center gap-1 mb-1', isLocked ? 'text-gray-400' : 'text-gray-500')}>
                <span className="text-xs">{__('Avg. Time', 'supercharger')}</span>
              </div>
              <p className={cn('font-semibold', isLocked ? 'text-gray-400' : 'text-gray-900')}>
                {isLocked ? '–' : formatReadTime(card.avg_read_time ?? 0)}
              </p>
            </div>
            <div>
              <div className={cn('flex items-center gap-1 mb-1', isLocked ? 'text-gray-400' : 'text-gray-500')}>
                <span className="text-xs">{__('Time', 'supercharger')}</span>
              </div>
              <p className={cn('font-semibold', isLocked ? 'text-gray-400' : 'text-gray-900')}>
                {isLocked ? '–' : formatReadTime(card.total_read_time ?? 0)}
              </p>
            </div>
          </>
        ) : null}
      </div>
    </div>
  );
}

interface OverallStatItemProps {
  label: string;
  value: string;
  change?: StatChange;
  icon: React.ComponentType<{ className?: string }>;
  metricKey: string;
  definitions?: MetricDefinitions;
}

function OverallStatItem({ label, value, change, icon: Icon, metricKey, definitions }: OverallStatItemProps) {
  const description = definitions?.[metricKey]?.description;

  const header = (
    <div className="flex items-start gap-1 mb-1">
      <Icon className="w-3.5 h-3.5 text-gray-400 flex-shrink-0 mt-px" />
      <p className="text-xs text-gray-500 tracking-wide leading-tight whitespace-nowrap">{label}</p>
    </div>
  );

  return (
    <div className="flex flex-col h-full">
      {description ? (
        <Tooltip>
          <TooltipTrigger asChild>
            <div className="cursor-help">{header}</div>
          </TooltipTrigger>
          <TooltipContent>{description}</TooltipContent>
        </Tooltip>
      ) : (
        header
      )}
      <p className="text-2xl font-bold text-gray-900">{value}</p>
      <div className="mt-auto pt-1">{change ? <TrendIndicator change={change} /> : <div className="h-5" />}</div>
    </div>
  );
}

function formatReadTime(seconds: number): string {
  // Round to avoid floating point issues.
  seconds = Math.round(seconds);

  if (seconds < 60) {
    return `${seconds}s`;
  }

  const hours = Math.floor(seconds / 3600);
  const minutes = Math.floor((seconds % 3600) / 60);
  const remainingSeconds = seconds % 60;

  if (hours > 0) {
    if (minutes === 0 && remainingSeconds === 0) {
      return `${hours}h`;
    }
    if (remainingSeconds === 0) {
      return `${hours}h ${minutes}m`;
    }
    return `${hours}h ${minutes}m`;
  }

  if (remainingSeconds === 0) {
    return `${minutes}m`;
  }
  return `${minutes}m ${remainingSeconds}s`;
}
