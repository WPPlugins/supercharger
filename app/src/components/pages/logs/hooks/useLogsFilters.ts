import { useLocalStorage } from '@/hooks/useLocalStorage';
import { LogFilters } from '../types';

const DEFAULT_FILTERS: LogFilters = {
  levels: [],
  component: '',
  module: '',
  search: '',
  page: 1,
  per_page: 50,
  order_by: 'timestamp',
  order: 'DESC',
};

export function useLogsFilters() {
  const [filters, setFilters] = useLocalStorage<LogFilters>('supercharger-logs-filters', DEFAULT_FILTERS);

  const updateFilters = (updates: Partial<LogFilters>) => {
    setFilters(prev => ({ ...prev, ...updates, page: 1 }));
  };

  const resetFilters = () => {
    setFilters(DEFAULT_FILTERS);
  };

  const handlePageChange = (page: number) => {
    setFilters(prev => ({ ...prev, page }));
  };

  return {
    filters,
    setFilters,
    updateFilters,
    resetFilters,
    handlePageChange,
  };
}
