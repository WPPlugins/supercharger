import { Badge } from '@/components/ui/badge';
import { LogEntry } from './types';
import { LOG_LEVEL_ICONS, LOG_LEVEL_COLORS } from './constants';
import { __ } from '@wordpress/i18n';

interface LogEntryComponentProps {
  log: LogEntry;
}

export function LogEntryComponent({ log }: LogEntryComponentProps) {
  const formatTimestamp = (timestamp: string) => {
    return new Date(timestamp).toLocaleString();
  };

  const formatContext = (context: any) => {
    if (!context) return null;
    return JSON.stringify(context, null, 2);
  };

  return (
    <div className="p-4 hover:bg-muted/50">
      <div className="flex items-start gap-3">
        <div className="flex-shrink-0 mt-1">{LOG_LEVEL_ICONS[log.level]}</div>
        <div className="flex-1 min-w-0">
          <div className="flex flex-col gap-1 sm:flex-row sm:items-start sm:justify-between sm:gap-4">
            <div className="flex-1 min-w-0">
              <div className="flex flex-wrap items-center gap-2 mb-1">
                <Badge className={LOG_LEVEL_COLORS[log.level as keyof typeof LOG_LEVEL_COLORS]}>{log.level}</Badge>
                <span className="text-sm font-medium">{log.component}</span>
                {log.module && (
                  <>
                    <span className="text-muted-foreground">•</span>
                    <span className="text-sm text-muted-foreground">{log.module}</span>
                  </>
                )}
                {log.operation && (
                  <>
                    <span className="text-muted-foreground">•</span>
                    <span className="text-sm text-muted-foreground">{log.operation}</span>
                  </>
                )}
              </div>
              <p className="text-sm text-foreground mb-2">{log.message}</p>
              {log.context && (
                <details className="text-xs">
                  <summary className="cursor-pointer text-muted-foreground hover:text-foreground">{__('Context', 'supercharger')}</summary>
                  <pre className="mt-2 p-2 bg-muted rounded text-xs overflow-x-auto">{formatContext(log.context)}</pre>
                </details>
              )}
            </div>
            <div className="text-xs text-muted-foreground text-left sm:text-right shrink-0">
              <div>{formatTimestamp(log.timestamp)}</div>
              {log.ip_address && <div className="mt-1">{log.ip_address}</div>}
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}
