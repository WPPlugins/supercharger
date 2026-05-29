// Cleanup Stats Field Renderer - displays cache, statistics, and logs data with clear functionality
import { useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import {
  CircleStackIcon,
  ChartBarIcon,
  DocumentTextIcon,
  TrashIcon,
  ClockIcon,
  ArrowPathIcon,
} from '@heroicons/react/24/outline';
import {
  useGetCleanupStatsQuery,
  useClearCacheMutation,
  useClearStatisticsMutation,
  useClearLogsMutation,
} from '@/store/api/cleanup';
import { cn } from '@/lib/utils';

function formatBytes(bytes: number): string {
  if (bytes === 0) return '0 B';
  const k = 1024;
  const sizes = ['B', 'KB', 'MB', 'GB'];
  const i = Math.floor(Math.log(bytes) / Math.log(k));
  return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
}

function formatDate(dateStr: string | null): string {
  if (!dateStr) return __('N/A', 'supercharger');
  const date = new Date(dateStr);
  return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
}

function formatNextCleanup(timestamp: number | null): string {
  if (!timestamp) return __('Not scheduled', 'supercharger');
  const date = new Date(timestamp * 1000);
  return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });
}

export function CleanupStatsFieldRenderer() {
  const [selectedCacheGroup, setSelectedCacheGroup] = useState<string>('all');
  const { data, isLoading, isFetching, refetch } = useGetCleanupStatsQuery(undefined, {
    refetchOnMountOrArgChange: true,
  });
  const [clearCache, { isLoading: isClearingCache }] = useClearCacheMutation();
  const [clearStatistics, { isLoading: isClearingStats }] = useClearStatisticsMutation();
  const [clearLogs, { isLoading: isClearingLogs }] = useClearLogsMutation();

  const handleClearCache = async () => {
    try {
      await clearCache({ group: selectedCacheGroup === 'all' ? undefined : selectedCacheGroup }).unwrap();
      setSelectedCacheGroup('all');
      refetch();
    } catch (error) {
      console.error('Failed to clear cache:', error);
    }
  };

  const handleClearStatistics = async () => {
    try {
      await clearStatistics().unwrap();
      refetch();
    } catch (error) {
      console.error('Failed to clear statistics:', error);
    }
  };

  const handleClearLogs = async () => {
    try {
      await clearLogs().unwrap();
      refetch();
    } catch (error) {
      console.error('Failed to clear logs:', error);
    }
  };

  // Get cache stats for selected group
  const getCacheStats = () => {
    if (!data?.cache) return { entries: 0, size: 0 };

    if (selectedCacheGroup === 'all') {
      return {
        entries: data.cache.active_entries,
        size: data.cache.total_size,
      };
    }

    const group = data.cache.groups?.find(g => g.slug === selectedCacheGroup);
    return group || { entries: 0, size: 0 };
  };

  const cacheStats = getCacheStats();

  if (isLoading) {
    return (
      <div className="space-y-4">
        <Skeleton className="h-14 w-full" />
        <Skeleton className="h-14 w-full" />
        <Skeleton className="h-14 w-full" />
      </div>
    );
  }

  // Show fetching indicator (not initial load, but background refresh)
  const isRefreshing = isFetching && !isLoading;

  return (
    <div className="space-y-4">
      {/* Refreshing indicator */}
      {isRefreshing && (
        <div className="flex items-center gap-2 text-xs text-gray-500">
          <ArrowPathIcon className="w-3.5 h-3.5 animate-spin" />
          <span>{__('Updating...', 'supercharger')}</span>
        </div>
      )}

      {/* Cache Section */}
      <Card className={cn('p-4', isRefreshing && 'opacity-60')}>
        <div className="flex items-center justify-between gap-4">
          <div className="flex items-center gap-3 min-w-0">
            <div className="p-2 rounded-lg bg-brand-50 text-brand-600 shrink-0">
              <CircleStackIcon className="w-5 h-5" />
            </div>
            <div className="min-w-0">
              <div className="font-medium text-gray-900">{__('Cache', 'supercharger')}</div>
              <div className="text-sm text-gray-500 flex items-center gap-3">
                <span>{/* translators: %s: formatted number of cache entries */ sprintf(__('%s entries', 'supercharger'), cacheStats.entries.toLocaleString())}</span>
                <span className="text-gray-300">|</span>
                <span>{formatBytes(cacheStats.size)}</span>
              </div>
            </div>
          </div>

          <div className="flex items-center gap-2 shrink-0">
            <Select value={selectedCacheGroup} onValueChange={setSelectedCacheGroup}>
              <SelectTrigger className="w-[220px] h-8">
                <SelectValue placeholder={__('Select scope', 'supercharger')} />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="all">{__('All Plugin', 'supercharger')}</SelectItem>
                {data?.cache.groups?.map(group => (
                  <SelectItem key={group.slug} value={group.slug}>
                    {group.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>

            <Button
              variant="outline"
              size="sm"
              onClick={handleClearCache}
              disabled={isClearingCache || cacheStats.entries === 0}
              className={cn('gap-1.5 text-destructive border-destructive hover:bg-destructive hover:text-destructive-foreground', isClearingCache && 'opacity-50')}
            >
              <TrashIcon className="w-4 h-4" />
              {isClearingCache ? __('Clearing...', 'supercharger') : __('Clear', 'supercharger')}
            </Button>
          </div>
        </div>

        {/* Cache groups breakdown */}
        {selectedCacheGroup === 'all' &&
          data?.cache.groups &&
          data.cache.groups.length > 0 &&
          data.cache.groups.some(g => g.entries > 0) && (
            <div className="flex flex-wrap gap-2 pt-3 border-t border-gray-100">
              {data.cache.groups
                .filter(g => g.entries > 0)
                .map(group => (
                  <div key={group.slug} className="px-2.5 py-1 bg-gray-100 rounded-full text-xs text-gray-600">
                    {group.name}: <span className="font-medium">{group.entries}</span> ({formatBytes(group.size)})
                  </div>
                ))}
            </div>
          )}
      </Card>

      {/* Statistics Section */}
      <Card className={cn('p-4', isRefreshing && 'opacity-60')}>
        <div className="flex items-center justify-between gap-4">
          <div className="flex items-center gap-3 min-w-0">
            <div className="p-2 rounded-lg bg-purple-50 text-purple-600 shrink-0">
              <ChartBarIcon className="w-5 h-5" />
            </div>
            <div className="min-w-0">
              <div className="font-medium text-gray-900">{__('Statistics', 'supercharger')}</div>
              <div className="text-sm text-gray-500 flex items-center gap-3">
                <span>{/* translators: %s: formatted number of statistics records */ sprintf(__('%s records', 'supercharger'), (data?.statistics.count || 0).toLocaleString())}</span>
                <span className="text-gray-300">|</span>
                <span>{formatBytes(data?.statistics.size || 0)}</span>
                {data?.statistics.oldest && (
                  <>
                    <span className="text-gray-300">|</span>
                    <span>{/* translators: %s: formatted date of the oldest record */ sprintf(__('Since %s', 'supercharger'), formatDate(data.statistics.oldest))}</span>
                  </>
                )}
              </div>
            </div>
          </div>

          <Button
            variant="outline"
            size="sm"
            onClick={handleClearStatistics}
            disabled={isClearingStats || !data?.statistics.count}
            className={cn('gap-1.5 shrink-0 text-destructive border-destructive hover:bg-destructive hover:text-destructive-foreground', isClearingStats && 'opacity-50')}
          >
            <TrashIcon className="w-4 h-4" />
            {isClearingStats ? __('Clearing...', 'supercharger') : __('Clear', 'supercharger')}
          </Button>
        </div>
      </Card>

      {/* Logs Section */}
      <Card className={cn('p-4', isRefreshing && 'opacity-60')}>
        <div className="flex items-center justify-between gap-4">
          <div className="flex items-center gap-3 min-w-0">
            <div className="p-2 rounded-lg bg-amber-50 text-amber-600 shrink-0">
              <DocumentTextIcon className="w-5 h-5" />
            </div>
            <div className="min-w-0">
              <div className="font-medium text-gray-900">{__('Logs', 'supercharger')}</div>
              <div className="text-sm text-gray-500 flex items-center gap-3">
                <span>{/* translators: %s: formatted number of log records */ sprintf(__('%s records', 'supercharger'), (data?.logs.count || 0).toLocaleString())}</span>
                <span className="text-gray-300">|</span>
                <span>{formatBytes(data?.logs.size || 0)}</span>
                {data?.logs.oldest && (
                  <>
                    <span className="text-gray-300">|</span>
                    <span>{/* translators: %s: formatted date of the oldest log record */ sprintf(__('Since %s', 'supercharger'), formatDate(data.logs.oldest))}</span>
                  </>
                )}
              </div>
            </div>
          </div>

          <Button
            variant="outline"
            size="sm"
            onClick={handleClearLogs}
            disabled={isClearingLogs || !data?.logs.count}
            className={cn('gap-1.5 shrink-0 text-destructive border-destructive hover:bg-destructive hover:text-destructive-foreground', isClearingLogs && 'opacity-50')}
          >
            <TrashIcon className="w-4 h-4" />
            {isClearingLogs ? __('Clearing...', 'supercharger') : __('Clear', 'supercharger')}
          </Button>
        </div>
      </Card>

      {/* Next Cleanup Info */}
      {data?.next_cleanup && (data.next_cleanup.daily || data.next_cleanup.weekly) && (
        <div className="flex flex-col gap-1 text-xs text-gray-500 px-1">
          <div className="flex items-center gap-2">
            <ClockIcon className="w-4 h-4 shrink-0" />
            <span>{__('Next scheduled cleanup:', 'supercharger')}</span>
          </div>
          <div className="ml-6 flex flex-col gap-0.5">
            {data.next_cleanup.daily && (
              /* translators: %s: formatted date and time of the next daily cleanup */
              <span>{sprintf(__('Cache & Logs: %s (daily)', 'supercharger'), formatNextCleanup(data.next_cleanup.daily))}</span>
            )}
            {data.next_cleanup.weekly && (
              /* translators: %s: formatted date and time of the next weekly cleanup */
              <span>{sprintf(__('Statistics: %s (weekly)', 'supercharger'), formatNextCleanup(data.next_cleanup.weekly))}</span>
            )}
          </div>
        </div>
      )}
    </div>
  );
}
