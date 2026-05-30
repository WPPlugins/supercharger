import { Button } from '@/components/ui/button';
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
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { RefreshCw, Trash2, Download, ChevronDown } from 'lucide-react';
import { __ } from '@wordpress/i18n';

interface LogsHeaderProps {
  isLoading: boolean;
  onRefresh: () => void;
  onClearAll: () => void;
  onExport: (format: 'csv' | 'json') => void;
  isExporting?: boolean;
}

export function LogsHeader({ isLoading, onRefresh, onClearAll, onExport, isExporting = false }: LogsHeaderProps) {
  return (
    <div className="flex flex-col items-start gap-3 md:flex-row md:justify-between md:items-center">
      <h1 className="text-3xl font-bold">{__('Logs', 'supercharger')}</h1>
      <div className="flex flex-wrap gap-2">
        <Button variant="outline" size="sm" onClick={onRefresh} disabled={isLoading}>
          <RefreshCw className={`h-4 w-4 mr-2 ${isLoading ? 'animate-spin' : ''}`} />
          {__('Refresh', 'supercharger')}
        </Button>

        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <Button variant="outline" size="sm" disabled={isExporting}>
              <Download className={`h-4 w-4 mr-2 ${isExporting ? 'animate-pulse' : ''}`} />
              {__('Export', 'supercharger')}
              <ChevronDown className="h-4 w-4 ml-2" />
            </Button>
          </DropdownMenuTrigger>
          <DropdownMenuContent align="end">
            <DropdownMenuItem onClick={() => onExport('csv')} disabled={isExporting}>
              {__('Export as CSV', 'supercharger')}
            </DropdownMenuItem>
            <DropdownMenuItem onClick={() => onExport('json')} disabled={isExporting}>
              {__('Export as JSON', 'supercharger')}
            </DropdownMenuItem>
          </DropdownMenuContent>
        </DropdownMenu>

        <AlertDialog>
          <AlertDialogTrigger asChild>
            <Button
              variant="outline"
              size="sm"
              className="text-destructive border-destructive hover:bg-destructive hover:text-destructive-foreground"
            >
              <Trash2 className="h-4 w-4 mr-2" />
              {__('Clear All', 'supercharger')}
            </Button>
          </AlertDialogTrigger>
          <AlertDialogContent>
            <AlertDialogHeader>
              <AlertDialogTitle>{__('Clear all logs?', 'supercharger')}</AlertDialogTitle>
              <AlertDialogDescription>
                {__('This action will permanently delete all log entries. This cannot be undone.', 'supercharger')}
              </AlertDialogDescription>
            </AlertDialogHeader>
            <AlertDialogFooter>
              <AlertDialogCancel>{__('Cancel', 'supercharger')}</AlertDialogCancel>
              <AlertDialogAction onClick={onClearAll}>{__('Clear All Logs', 'supercharger')}</AlertDialogAction>
            </AlertDialogFooter>
          </AlertDialogContent>
        </AlertDialog>
      </div>
    </div>
  );
}
