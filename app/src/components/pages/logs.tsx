import { useToast } from '@/components/ui/use-toast';
import {
  useGetLogsQuery,
  useGetLogsMetadataQuery,
  useClearAllLogsMutation,
  useExportLogsMutation,
} from '@/store/api/logs';
import { LogsHeader } from './logs/Header';
import { LogsFilters } from './logs/Filters';
import { LogsList } from './logs/List';
import { LogsPagination } from './logs/Pagination';
import { useLogsFilters } from './logs/hooks/useLogsFilters';
import { __, sprintf } from '@wordpress/i18n';

export function LogsPage() {
  const { filters, updateFilters, resetFilters, handlePageChange } = useLogsFilters();

  const { data: logsData, isLoading, error, refetch } = useGetLogsQuery(filters);
  const { data: metadata } = useGetLogsMetadataQuery();
  const [clearAllLogs] = useClearAllLogsMutation();
  const [exportLogs, { isLoading: isExporting }] = useExportLogsMutation();
  const { toast } = useToast();

  const logs = logsData?.logs || [];
  const totalCount = logsData?.total_count || 0;

  const handleClearAllLogs = async () => {
    try {
      await clearAllLogs().unwrap();
      toast({
        title: __('Success', 'supercharger'),
        description: __('All logs have been cleared successfully', 'supercharger'),
        variant: 'success',
      });
      refetch();
    } catch (error) {
      console.error('Error clearing logs:', error);
      toast({
        title: __('Error', 'supercharger'),
        description: __('Failed to clear logs', 'supercharger'),
        variant: 'destructive',
      });
    }
  };

  const handleExportLogs = async (format: 'csv' | 'json') => {
    try {
      const response = await exportLogs({ format }).unwrap();

      let content = response;
      if (format === 'csv') {
        content = response.replace(/\r?\n/g, '\r\n');
      }

      const blob = new Blob([content], {
        type: format === 'csv' ? 'text/csv;charset=utf-8' : 'application/json;charset=utf-8',
      });
      const url = window.URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = url;
      link.download = `supercharger-logs-${new Date().toISOString().slice(0, 19).replace(/:/g, '-')}.${format}`;
      document.body.appendChild(link);
      link.click();
      link.remove();
      window.URL.revokeObjectURL(url);

      toast({
        title: __('Success', 'supercharger'),
        /* translators: %s: export file format (e.g. CSV, JSON) */
        description: sprintf(__('Logs exported successfully as %s', 'supercharger'), format.toUpperCase()),
        variant: 'success',
      });
    } catch (error) {
      console.error('Error exporting logs:', error);
      toast({
        title: __('Error', 'supercharger'),
        description: __('Failed to export logs', 'supercharger'),
        variant: 'destructive',
      });
    }
  };

  return (
    <div className="page-container">
      <div className="space-y-6">
        <LogsHeader
          isLoading={isLoading}
          onRefresh={() => refetch()}
          onClearAll={handleClearAllLogs}
          onExport={handleExportLogs}
          isExporting={isExporting}
        />

        <LogsFilters
          filters={filters}
          metadata={metadata}
          totalCount={totalCount}
          onFiltersChange={updateFilters}
          onResetFilters={resetFilters}
        />

        <LogsList logs={logs} isLoading={isLoading} error={error} />

        <LogsPagination
          currentPage={filters.page}
          totalCount={totalCount}
          perPage={filters.per_page}
          onPageChange={handlePageChange}
        />
      </div>
    </div>
  );
}
