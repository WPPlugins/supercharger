export interface LogFilters {
  levels: string[];
  component: string;
  module: string;
  search: string;
  page: number;
  per_page: number;
  order_by: string;
  order: 'DESC' | 'ASC';
}

export interface LogEntry {
  id: number;
  level: string;
  component: string;
  module?: string;
  operation?: string;
  message: string;
  context?: any;
  timestamp: string;
  ip_address?: string;
}

export interface LogsData {
  logs: LogEntry[];
  total_count: number;
}

export interface LogsMetadata {
  components: string[];
  modules: string[];
}
