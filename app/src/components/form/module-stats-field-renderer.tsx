// Module Stats Field Renderer - displays engagement statistics for a module
import { useMemo, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { Card } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { ChartContainer, ChartTooltip, ChartTooltipContent, type ChartConfig } from '@/components/ui/chart';
import { LineChart, Line, XAxis, YAxis, CartesianGrid, ResponsiveContainer } from 'recharts';
import { EyeIcon, CursorArrowRaysIcon, ChartBarIcon, ClockIcon } from '@heroicons/react/24/outline';
import { useGetModulesStatsQuery, useGetTimeSeriesQuery, type Period } from '@/store/api/stats';
import { cn } from '@/lib/utils';

const PERIOD_OPTIONS: { value: Period; label: () => string }[] = [
  { value: 'today', label: () => __('Today', 'supercharger') },
  { value: '7d', label: () => '7d' },
  { value: '30d', label: () => '30d' },
  { value: 'all', label: () => __('All', 'supercharger') },
];

const chartConfig: ChartConfig = {
  impressions: {
    label: __('Impressions', 'supercharger'),
    color: '#5338ff',
  },
  clicks: {
    label: __('Clicks', 'supercharger'),
    color: '#10b981',
  },
  read_time: {
    label: __('Read Time', 'supercharger'),
    color: '#f59e0b',
  },
};

/**
 * Format tooltip value with appropriate unit.
 */
function formatTooltipValue(value: number, name: string): string {
  if (name === 'read_time') {
    return formatReadTime(value);
  }
  return value.toLocaleString();
}

/**
 * Get unit label for a metric.
 */
function getMetricUnit(name: string): string {
  switch (name) {
    case 'impressions':
      return __('views', 'supercharger');
    case 'clicks':
      return '';
    case 'read_time':
      return '';
    default:
      return '';
  }
}

interface ModuleStatsFieldRendererProps {
  moduleSlug: string;
}

export function ModuleStatsFieldRenderer({ moduleSlug }: ModuleStatsFieldRendererProps) {
  const [period, setPeriod] = useState<Period>('30d');
  const { data, isLoading } = useGetModulesStatsQuery(period);
  const { data: timeSeriesData, isLoading: seriesLoading } = useGetTimeSeriesQuery({ period, module: moduleSlug });

  const moduleData = data?.modules.find(m => m.slug === moduleSlug);
  const moduleStats = moduleData?.stats;
  const trackedMetrics = moduleData?.tracked_metrics;

  // Determine if this module tracks clicks or read_time.
  const tracksClicks = trackedMetrics?.clicks ?? true;
  const tracksReadTime = trackedMetrics?.read_time ?? false;
  const showReadTime = tracksReadTime && !tracksClicks;

  // Transform time series data for chart
  const chartData = useMemo(() => {
    if (!timeSeriesData?.series) return [];
    return Object.entries(timeSeriesData.series).map(([date, values]) => ({
      date: formatDate(date),
      impressions: values.impressions,
      clicks: values.clicks,
      read_time: values.read_time,
    }));
  }, [timeSeriesData]);

  if (isLoading) {
    return (
      <div className="space-y-3">
        <Skeleton className="h-8 w-48" />
        <div className="flex gap-4">
          <div className="w-[30%] space-y-3">
            {[...Array(3)].map((_, i) => (
              <Skeleton key={i} className="h-16 rounded-lg" />
            ))}
          </div>
          <Skeleton className="w-[70%] h-[180px] rounded-lg" />
        </div>
      </div>
    );
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h3 className="text-lg font-medium text-gray-900">{__('Engagement Statistics', 'supercharger')}</h3>
        <div className="flex items-center gap-1">
          {PERIOD_OPTIONS.map(option => (
            <button
              key={option.value}
              onClick={() => setPeriod(option.value)}
              className={cn(
                'px-2 py-1 text-xs font-medium rounded transition-colors',
                period === option.value ? 'bg-brand-600 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'
              )}
            >
              {option.label()}
            </button>
          ))}
        </div>
      </div>

      <div className="flex flex-col lg:flex-row gap-4">
        {/* Stats cards - max 150px width, stacked vertically */}
        <div className="w-full lg:w-[200px] lg:shrink-0 flex flex-col gap-2">
          <StatCard title={__('Impressions', 'supercharger')} value={moduleStats?.impressions || 0} icon={EyeIcon} color="blue" />
          {tracksClicks ? (
            <>
              <StatCard title={__('Clicks', 'supercharger')} value={moduleStats?.clicks || 0} icon={CursorArrowRaysIcon} color="green" />
              <StatCard title={__('CTR', 'supercharger')} value={`${moduleStats?.ctr || 0}%`} icon={ChartBarIcon} color="purple" />
            </>
          ) : tracksReadTime ? (
            <>
              <StatCard
                title={__('Avg. Time', 'supercharger')}
                value={formatReadTime(moduleStats?.avg_read_time || 0)}
                icon={ClockIcon}
                color="green"
              />
              <StatCard title={__('Time', 'supercharger')} value={formatReadTime(moduleStats?.total_read_time || 0)} icon={ClockIcon} color="orange" />
            </>
          ) : null}
        </div>

        {/* Chart - takes remaining width */}
        <div className="flex-1 min-w-0">
          <Card className="p-3 h-full">
            {seriesLoading ? (
              <Skeleton className="h-[140px] w-full" />
            ) : chartData.length > 0 ? (
              <>
                <ChartContainer config={chartConfig} className="h-[140px]">
                  <ResponsiveContainer width="100%" height="100%">
                    <LineChart data={chartData} margin={{ top: 5, right: 10, left: -20, bottom: 5 }}>
                      <CartesianGrid strokeDasharray="3 3" stroke="#e5e7eb" />
                      <XAxis dataKey="date" tick={{ fontSize: 10 }} tickLine={false} axisLine={false} />
                      <YAxis tick={{ fontSize: 10 }} tickLine={false} axisLine={false} />
                      <ChartTooltip
                        content={
                          <ChartTooltipContent
                            formatter={(value, name, item) => {
                              const config = chartConfig[name as keyof typeof chartConfig];
                              const unit = getMetricUnit(name as string);
                              const formattedValue = formatTooltipValue(value as number, name as string);
                              return (
                                <div className="flex w-full items-center justify-between gap-4">
                                  <div className="flex items-center gap-2">
                                    <div
                                      className="h-2.5 w-2.5 shrink-0 rounded-[2px]"
                                      style={{ backgroundColor: item.color }}
                                    />
                                    <span className="text-muted-foreground">{config?.label || name}</span>
                                  </div>
                                  <span className="font-mono font-medium tabular-nums">
                                    {formattedValue}
                                    {unit && <span className="text-muted-foreground ml-1">{unit}</span>}
                                  </span>
                                </div>
                              );
                            }}
                          />
                        }
                      />
                      <Line
                        type="monotone"
                        dataKey="impressions"
                        stroke="var(--color-impressions)"
                        strokeWidth={2}
                        dot={false}
                      />
                      {showReadTime ? (
                        <Line type="monotone" dataKey="read_time" stroke="var(--color-read_time)" strokeWidth={2} dot={false} />
                      ) : (
                        <Line type="monotone" dataKey="clicks" stroke="var(--color-clicks)" strokeWidth={2} dot={false} />
                      )}
                    </LineChart>
                  </ResponsiveContainer>
                </ChartContainer>
                {/* Legend */}
                <div className="flex items-center justify-center gap-4 mt-2 pt-2 border-t border-gray-100">
                  <div className="flex items-center gap-1.5">
                    <div className="w-2 h-2 rounded-full bg-brand-500" />
                    <span className="text-xs text-gray-500">
                      {__('Impressions', 'supercharger')} <span className="text-gray-400">({__('views', 'supercharger')})</span>
                    </span>
                  </div>
                  <div className="flex items-center gap-1.5">
                    <div className={cn('w-2 h-2 rounded-full', showReadTime ? 'bg-amber-500' : 'bg-emerald-500')} />
                    <span className="text-xs text-gray-500">
                      {showReadTime ? (
                        <>
                          {__('Read Time', 'supercharger')} <span className="text-gray-400">({__('sec', 'supercharger')})</span>
                        </>
                      ) : (
                        __('Clicks', 'supercharger')
                      )}
                    </span>
                  </div>
                </div>
              </>
            ) : (
              <div className="h-[140px] flex items-center justify-center text-gray-400">
                <div className="text-center">
                  <ChartBarIcon className="w-8 h-8 mx-auto mb-1" />
                  <p className="text-xs">{__('No data', 'supercharger')}</p>
                </div>
              </div>
            )}
          </Card>
        </div>
      </div>
    </div>
  );
}

function formatDate(dateStr: string): string {
  const date = new Date(dateStr);
  return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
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

interface StatCardProps {
  title: string;
  value: number | string;
  icon: React.ComponentType<{ className?: string }>;
  color: 'blue' | 'green' | 'purple' | 'orange';
}

const colorClasses = {
  blue: 'bg-brand-50 text-brand-600',
  green: 'bg-green-50 text-green-600',
  purple: 'bg-purple-50 text-purple-600',
  orange: 'bg-amber-50 text-amber-600',
};

function StatCard({ title, value, icon: Icon, color }: StatCardProps) {
  return (
    <Card className="p-3">
      <div className="flex items-center gap-3">
        <div className={cn('p-2 rounded-lg', colorClasses[color])}>
          <Icon className="w-4 h-4" />
        </div>
        <div>
          <p className="text-xs text-gray-500">{title}</p>
          <p className="text-lg font-semibold text-gray-900">
            {typeof value === 'number' ? value.toLocaleString() : value}
          </p>
        </div>
      </div>
    </Card>
  );
}
