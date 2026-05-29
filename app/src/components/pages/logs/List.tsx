import { Card, CardContent } from '@/components/ui/card';
import { RefreshCw } from 'lucide-react';
import { LogEntry } from './types';
import { LogEntryComponent } from './Entry';
import { __ } from '@wordpress/i18n';

interface LogsListProps {
  logs: LogEntry[];
  isLoading: boolean;
  error?: any;
}

export function LogsList({ logs, isLoading, error }: LogsListProps) {
  if (isLoading) {
    return (
      <Card>
        <CardContent className="p-0">
          <div className="flex justify-center items-center h-64">
            <RefreshCw className="h-8 w-8 animate-spin text-muted-foreground" />
          </div>
        </CardContent>
      </Card>
    );
  }

  if (error) {
    return (
      <Card>
        <CardContent className="p-0">
          <div className="flex justify-center items-center h-64 text-red-500">
            {__('Failed to load logs. Please try again.', 'supercharger')}
          </div>
        </CardContent>
      </Card>
    );
  }

  if (logs.length === 0) {
    return (
      <Card>
        <CardContent className="p-0">
          <div className="flex justify-center items-center h-64 text-muted-foreground">{__('No logs found', 'supercharger')}</div>
        </CardContent>
      </Card>
    );
  }

  return (
    <Card>
      <CardContent className="p-0">
        <div className="divide-y">
          {logs.map(log => (
            <LogEntryComponent key={log.id} log={log} />
          ))}
        </div>
      </CardContent>
    </Card>
  );
}
