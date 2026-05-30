// Statistics page - detailed module engagement analytics
import { useState, useMemo } from 'react';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { Tooltip, TooltipTrigger, TooltipContent } from '@/components/ui/tooltip';
import { TrendIndicator } from '@/components/ui/trend-indicator';
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
  AlertDialogTrigger,
} from '@/components/ui/alert-dialog';
import { ChartContainer, ChartTooltip, ChartTooltipContent, type ChartConfig } from '@/components/ui/chart';
import { LineChart, Line, XAxis, YAxis, CartesianGrid } from 'recharts';
import { StarIcon as StarSolidIcon, UsersIcon } from '@heroicons/react/24/solid';
import {
  StarIcon as StarOutlineIcon,
  EyeIcon,
  CursorArrowRaysIcon,
  ChartBarIcon,
  InformationCircleIcon,
  ArrowPathIcon,
  TrashIcon,
  LockClosedIcon,
  ClockIcon,
} from '@heroicons/react/24/outline';
import {
  useGetOverallStatsQuery,
  useGetModulesStatsQuery,
  useGetTimeSeriesQuery,
  useToggleFavoriteMutation,
  useGetFavoritesQuery,
  useClearStatsMutation,
  type Period,
  type ModuleWithStats,
  type StatChange,
  type MetricDefinitions,
} from '@/store/api/stats';
import { useToast } from '@/components/ui/use-toast';
import { useGetConfigQuery } from '@/store/api/config';
import { isFeatureLocked } from '@/lib/license';
import { cn } from '@/lib/utils';
import { useUpgradeAction } from '@/lib/upgrade';
import { __, sprintf } from '@wordpress/i18n';

function getPeriodOptions(): { value: Period; label: string }[] {
  return [
    { value: 'today', label: __('Today', 'supercharger') },
    { value: '7d', label: __('7 Days', 'supercharger') },
    { value: '30d', label: __('30 Days', 'supercharger') },
    { value: 'all', label: __('All Time', 'supercharger') },
  ];
}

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

export function Statistics() {
  const [period, setPeriod] = useState<Period>('30d');
  const [selectedModule, setSelectedModule] = useState<string>('');
  const periodOptions = getPeriodOptions();

  const { data: config } = useGetConfigQuery();
  const isProUser = config?.license === 'pro';
  const handleUpgrade = useUpgradeAction();

  const {
    data: overallData,
    isLoading: overallLoading,
    isFetching: overallFetching,
    refetch: refetchOverall,
  } = useGetOverallStatsQuery(period);
  const { data: modulesData, isLoading: modulesLoading, refetch: refetchModules } = useGetModulesStatsQuery(period);
  const {
    data: timeSeriesData,
    isLoading: seriesLoading,
    refetch: refetchSeries,
  } = useGetTimeSeriesQuery({ period, module: selectedModule });
  const { data: favoritesData } = useGetFavoritesQuery();
  const [toggleFavorite] = useToggleFavoriteMutation();
  const [clearStats, { isLoading: isClearing }] = useClearStatsMutation();
  const { toast } = useToast();

  const favorites = favoritesData?.favorites || [];
  const isRefreshing = overallFetching;

  // Determine chart mode based on selected module
  // - Overall (no module selected): show all 3 lines (impressions, clicks, read_time)
  // - Module with clicks: show impressions + clicks
  // - Module with read_time: show impressions + read_time
  const isOverallMode = !selectedModule;
  const trackedMetrics = timeSeriesData?.tracked_metrics;
  const showReadTimeOnly = !isOverallMode && trackedMetrics?.read_time === true && trackedMetrics?.clicks === false;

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

  // Get modules in same order as Modules page (sorted by license tier, then alphabetically)
  const sortedModules = useMemo(() => {
    if (!modulesData?.modules) return [];
    return modulesData.modules;
  }, [modulesData]);

  const handleToggleFavorite = async (moduleSlug: string) => {
    try {
      await toggleFavorite(moduleSlug).unwrap();
    } catch (err) {
      console.error('Failed to toggle favorite:', err);
    }
  };

  const handleRefresh = () => {
    refetchOverall();
    refetchModules();
    refetchSeries();
  };

  const handleClearStats = async () => {
    try {
      const result = await clearStats().unwrap();
      if (result.success) {
        toast({
          title: __('Statistics cleared', 'supercharger'),
          description: __('All statistics data has been removed.', 'supercharger'),
          variant: 'success',
        });
      } else {
        toast({ title: __('Failed to clear statistics', 'supercharger'), variant: 'destructive' });
      }
    } catch (err) {
      console.error('Clear stats error:', err);
      toast({ title: __('Failed to clear statistics', 'supercharger'), variant: 'destructive' });
    }
  };

  return (
    <div className="page-container">
      <div className="flex flex-col items-start gap-4 mb-8 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 className="text-3xl font-bold text-gray-900 mb-2">{__('Statistics', 'supercharger')}</h1>
          <p className="text-gray-600">{__('Detailed engagement analytics for your AI modules', 'supercharger')}</p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {periodOptions.map(option => (
            <Button
              key={option.value}
              variant={period === option.value ? 'default' : 'outline'}
              size="sm"
              onClick={() => setPeriod(option.value)}
              className={period === option.value ? 'bg-brand hover:bg-brand/90' : ''}
            >
              {option.label}
            </Button>
          ))}

          <Tooltip>
            <TooltipTrigger asChild>
              <Button variant="outline" size="sm" onClick={handleRefresh} disabled={isRefreshing} className="ml-6">
                <ArrowPathIcon className={cn('h-4 w-4', isRefreshing && 'animate-spin')} />
              </Button>
            </TooltipTrigger>
            <TooltipContent>{__('Refresh statistics', 'supercharger')}</TooltipContent>
          </Tooltip>

          <AlertDialog>
            <Tooltip>
              <TooltipTrigger asChild>
                <AlertDialogTrigger asChild>
                  <Button
                    variant="outline"
                    size="sm"
                    className="text-destructive border-destructive hover:bg-destructive hover:text-destructive-foreground"
                    disabled={isClearing}
                  >
                    <TrashIcon className="h-4 w-4" />
                  </Button>
                </AlertDialogTrigger>
              </TooltipTrigger>
              <TooltipContent>{__('Clear all statistics', 'supercharger')}</TooltipContent>
            </Tooltip>
            <AlertDialogContent>
              <AlertDialogHeader>
                <AlertDialogTitle>{__('Clear all statistics?', 'supercharger')}</AlertDialogTitle>
                <AlertDialogDescription>
                  {__('This action will permanently delete all engagement statistics for all modules. This cannot be undone.', 'supercharger')}
                </AlertDialogDescription>
              </AlertDialogHeader>
              <AlertDialogFooter>
                <AlertDialogCancel>{__('Cancel', 'supercharger')}</AlertDialogCancel>
                <AlertDialogAction onClick={handleClearStats} className="bg-red-600 hover:bg-red-700">
                  {__('Clear All', 'supercharger')}
                </AlertDialogAction>
              </AlertDialogFooter>
            </AlertDialogContent>
          </AlertDialog>
        </div>
      </div>

      {/* Overall Stats Cards */}
      <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-4 mb-8">
        {overallLoading ? (
          [...Array(5)].map((_, i) => <Skeleton key={i} className="h-28 rounded-lg" />)
        ) : (
          <>
            <StatCard
              title={__('Total Impressions', 'supercharger')}
              value={overallData?.stats.impressions || 0}
              icon={EyeIcon}
              change={overallData?.changes?.impressions}
              metricKey="impressions"
              definitions={overallData?.metric_definitions}
            />
            <StatCard
              title={__('Unique Visitors', 'supercharger')}
              value={overallData?.stats.unique_visitors || 0}
              icon={UsersIcon}
              change={overallData?.changes?.unique_visitors}
              metricKey="unique_visitors"
              definitions={overallData?.metric_definitions}
            />
            <StatCard
              title={__('Read Time', 'supercharger')}
              value={formatReadTime(overallData?.stats.total_read_time || 0)}
              icon={ClockIcon}
              change={overallData?.changes?.total_read_time}
              metricKey="total_read_time"
              definitions={overallData?.metric_definitions}
            />
            <StatCard
              title={__('Total Clicks', 'supercharger')}
              value={overallData?.stats.clicks || 0}
              icon={CursorArrowRaysIcon}
              change={overallData?.changes?.clicks}
              metricKey="clicks"
              definitions={overallData?.metric_definitions}
            />
            <StatCard
              title={__('Overall CTR', 'supercharger')}
              value={`${overallData?.stats.ctr || 0}%`}
              icon={ChartBarIcon}
              change={overallData?.changes?.ctr}
              metricKey="ctr"
              definitions={overallData?.metric_definitions}
            />
          </>
        )}
      </div>

      {/* Module Breakdown - Full Width Grid */}
      <Card className="p-6 mb-6">
        <h3 className="text-lg font-semibold mb-4">{__('Module Breakdown', 'supercharger')}</h3>
        {modulesLoading ? (
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
            {[...Array(8)].map((_, i) => (
              <Skeleton key={i} className="h-24 rounded-lg" />
            ))}
          </div>
        ) : (
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
            {sortedModules
              .filter(module => module.enabled)
              .map(module => {
                const moduleLocked = isFeatureLocked(module.license, config?.license || 'free');
                return (
                  <ModuleCard
                    key={module.slug}
                    module={module}
                    isSelected={selectedModule === module.slug}
                    isFavorite={favorites.includes(module.slug)}
                    onSelect={() => isProUser && setSelectedModule(module.slug === selectedModule ? '' : module.slug)}
                    onToggleFavorite={() => handleToggleFavorite(module.slug)}
                    isLocked={moduleLocked}
                    isClickDisabled={!isProUser}
                    canToggleFavorite={isProUser}
                  />
                );
              })}
          </div>
        )}
      </Card>

      {/* Engagement Chart */}
      <Card className="p-6">
        <div className="flex items-center justify-between mb-6">
          <div className="flex items-center gap-2">
            <h3 className="text-lg font-semibold">
              {selectedModule
                ? /* translators: %s: module title/name */ sprintf(__('%s Engagement', 'supercharger'), modulesData?.modules.find(m => m.slug === selectedModule)?.title || selectedModule)
                : __('Overall Engagement', 'supercharger')}
            </h3>
            {!isProUser && !selectedModule && (
              <Tooltip>
                <TooltipTrigger asChild>
                  <span
                    role="button"
                    tabIndex={0}
                    onClick={handleUpgrade}
                    onKeyDown={e => {
                      if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        handleUpgrade();
                      }
                    }}
                    className="inline-flex items-center text-gray-400 hover:text-gray-600 cursor-pointer"
                    aria-label={__('Detailed analytics is a PRO feature — upgrade to unlock', 'supercharger')}
                  >
                    <LockClosedIcon className="w-4 h-4" />
                  </span>
                </TooltipTrigger>
                <TooltipContent>{__('Detailed per-module analytics available in PRO — click to upgrade', 'supercharger')}</TooltipContent>
              </Tooltip>
            )}
          </div>
          {selectedModule && (
            <button onClick={() => setSelectedModule('')} className="text-sm text-brand-600 hover:text-brand-800">
              {__('Show All Modules', 'supercharger')}
            </button>
          )}
        </div>

        {seriesLoading ? (
          <Skeleton className="h-72 w-full" />
        ) : chartData.length > 0 ? (
          <ChartContainer config={chartConfig} className="h-72">
            <LineChart data={chartData}>
              <CartesianGrid strokeDasharray="3 3" />
              <XAxis dataKey="date" />
              <YAxis />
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
              {/* In overall mode, only show impressions (clicks/read_time have different scales and mix different module types).
                  In per-module mode, show the appropriate secondary metric. */}
              {!isOverallMode &&
                (showReadTimeOnly ? (
                  <Line
                    type="monotone"
                    dataKey="read_time"
                    stroke="var(--color-read_time)"
                    strokeWidth={2}
                    dot={false}
                  />
                ) : (
                  <Line type="monotone" dataKey="clicks" stroke="var(--color-clicks)" strokeWidth={2} dot={false} />
                ))}
            </LineChart>
          </ChartContainer>
        ) : (
          <div className="h-72 flex items-center justify-center text-gray-500">
            <div className="text-center">
              <ChartBarIcon className="w-12 h-12 mx-auto mb-2 text-gray-300" />
              <p>{__('No data available for this period', 'supercharger')}</p>
            </div>
          </div>
        )}

        <div className="flex items-center justify-center gap-8 mt-4">
          <div className="flex items-center gap-2">
            <div className="w-3 h-3 rounded-full bg-brand-500" />
            <span className="text-sm text-gray-600">
              {__('Impressions', 'supercharger')} <span className="text-gray-400">({__('views', 'supercharger')})</span>
            </span>
          </div>
          {!isOverallMode && (
            <div className="flex items-center gap-2">
              <div className={cn('w-3 h-3 rounded-full', showReadTimeOnly ? 'bg-amber-500' : 'bg-emerald-500')} />
              <span className="text-sm text-gray-600">
                {showReadTimeOnly ? (
                  <>
                    {__('Read Time', 'supercharger')} <span className="text-gray-400">({__('sec', 'supercharger')})</span>
                  </>
                ) : (
                  __('Clicks', 'supercharger')
                )}
              </span>
            </div>
          )}
        </div>
      </Card>
    </div>
  );
}

function formatDate(dateStr: string): string {
  const date = new Date(dateStr);
  return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
}

interface StatCardProps {
  title: string;
  value: number | string;
  icon: React.ComponentType<{ className?: string }>;
  change?: StatChange;
  metricKey: string;
  definitions?: MetricDefinitions;
}

function StatCard({ title, value, icon: Icon, change, metricKey, definitions }: StatCardProps) {
  const description = definitions?.[metricKey]?.description;

  return (
    <Card className="p-4 flex flex-col h-full">
      <div className="flex items-center justify-between mb-2">
        <div className="flex items-center gap-1">
          <p className="text-sm text-gray-500 whitespace-nowrap">{title}</p>
          {description && (
            <Tooltip>
              <TooltipTrigger asChild>
                <button type="button" className="text-gray-400 hover:text-gray-600">
                  <InformationCircleIcon className="w-4 h-4" />
                </button>
              </TooltipTrigger>
              <TooltipContent>{description}</TooltipContent>
            </Tooltip>
          )}
        </div>
        <Icon className="w-6 h-6 text-gray-400 flex-shrink-0" />
      </div>
      <p className="text-2xl font-bold text-gray-900 flex-1 flex items-center">{typeof value === 'number' ? value.toLocaleString() : value}</p>
      <div className="h-5 mt-1">
        {change ? <TrendIndicator change={change} /> : <span className="text-xs text-gray-400">{__('No data', 'supercharger')}</span>}
      </div>
    </Card>
  );
}

interface ModuleCardProps {
  module: ModuleWithStats;
  isSelected: boolean;
  isFavorite: boolean;
  onSelect: () => void;
  onToggleFavorite: () => void;
  isLocked?: boolean;
  isClickDisabled?: boolean;
  canToggleFavorite?: boolean;
}

function ModuleCard({
  module,
  isSelected,
  isFavorite,
  onSelect,
  onToggleFavorite,
  isLocked,
  isClickDisabled,
  canToggleFavorite = false,
}: ModuleCardProps) {
  const canClick = !isLocked && !isClickDisabled;
  const handleUpgrade = useUpgradeAction();

  // Determine what metrics to show based on tracked_metrics.
  const tracksClicks = module.tracked_metrics?.clicks ?? true;
  const tracksReadTime = module.tracked_metrics?.read_time ?? false;

  const handleCardClick = () => {
    if (isLocked) {
      handleUpgrade();
      return;
    }
    if (canClick) {
      onSelect();
    }
  };

  return (
    <div
      className={cn(
        'p-4 rounded-lg border transition-colors',
        isLocked || canClick ? 'cursor-pointer' : 'cursor-default',
        isSelected ? 'border-brand-500 bg-brand-50' : 'border-gray-200',
        (isLocked || (canClick && !isSelected)) && 'hover:border-gray-300 hover:bg-gray-50'
      )}
      onClick={isLocked || canClick ? handleCardClick : undefined}
    >
      <div className="flex items-center justify-between mb-3">
        <div className="flex items-center gap-2 min-w-0">
          {module.icon && (
            <span
              className={cn(
                'inline-block w-5 h-5 flex-shrink-0 [&>svg]:w-5 [&>svg]:h-5',
                isLocked ? 'text-gray-400' : 'text-gray-600'
              )}
              aria-hidden
              dangerouslySetInnerHTML={{ __html: module.icon }}
            />
          )}
          <span className={cn('font-medium text-sm truncate', isLocked && 'text-gray-500')}>{module.title}</span>
        </div>
        {isLocked ? (
          <Tooltip>
            <TooltipTrigger asChild>
              <span className="flex-shrink-0">
                <LockClosedIcon className="w-4 h-4 text-gray-400" />
              </span>
            </TooltipTrigger>
            <TooltipContent>{__('PRO feature — click to upgrade', 'supercharger')}</TooltipContent>
          </Tooltip>
        ) : canToggleFavorite ? (
          <button
            onClick={e => {
              e.stopPropagation();
              onToggleFavorite();
            }}
            className="p-1 hover:bg-gray-100 rounded transition-colors flex-shrink-0"
            title={isFavorite ? __('Remove from dashboard', 'supercharger') : __('Add to dashboard', 'supercharger')}
          >
            {isFavorite ? (
              <StarSolidIcon className="w-4 h-4 text-amber-400" />
            ) : (
              <StarOutlineIcon className="w-4 h-4 text-gray-400" />
            )}
          </button>
        ) : null}
      </div>
      <div className="grid grid-cols-3 gap-2 text-xs">
        <div>
          <span className={cn('block', isLocked ? 'text-gray-300' : 'text-gray-400')}>{__('Views', 'supercharger')}</span>
          <span className={cn('font-semibold', isLocked ? 'text-gray-300' : 'text-gray-900')}>
            {isLocked ? '–' : module.stats.impressions.toLocaleString()}
          </span>
        </div>
        {tracksClicks ? (
          <>
            <div>
              <span className={cn('block', isLocked ? 'text-gray-300' : 'text-gray-400')}>{__('Clicks', 'supercharger')}</span>
              <span className={cn('font-semibold', isLocked ? 'text-gray-300' : 'text-gray-900')}>
                {isLocked ? '–' : module.stats.clicks.toLocaleString()}
              </span>
            </div>
            <div>
              <span className={cn('block', isLocked ? 'text-gray-300' : 'text-gray-400')}>{__('CTR', 'supercharger')}</span>
              <span className={cn('font-semibold', isLocked ? 'text-gray-300' : 'text-gray-900')}>
                {isLocked ? '–' : `${module.stats.ctr}%`}
              </span>
            </div>
          </>
        ) : tracksReadTime ? (
          <>
            <div>
              <span className={cn('block', isLocked ? 'text-gray-300' : 'text-gray-400')}>{__('Avg. Time', 'supercharger')}</span>
              <span className={cn('font-semibold', isLocked ? 'text-gray-300' : 'text-gray-900')}>
                {isLocked ? '–' : formatReadTime(module.stats.avg_read_time ?? 0)}
              </span>
            </div>
            <div>
              <span className={cn('block', isLocked ? 'text-gray-300' : 'text-gray-400')}>{__('Time', 'supercharger')}</span>
              <span className={cn('font-semibold', isLocked ? 'text-gray-300' : 'text-gray-900')}>
                {isLocked ? '–' : formatReadTime(module.stats.total_read_time ?? 0)}
              </span>
            </div>
          </>
        ) : null}
      </div>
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
