import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Checkbox } from '@/components/ui/checkbox';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Filter, Search, ChevronDown } from 'lucide-react';
import { LogFilters, LogsMetadata } from './types';
import { LOG_LEVEL_ICONS, LOG_LEVELS } from './constants';
import { __, sprintf } from '@wordpress/i18n';

interface LogsFiltersProps {
  filters: LogFilters;
  metadata?: LogsMetadata;
  totalCount: number;
  onFiltersChange: (updates: Partial<LogFilters>) => void;
  onResetFilters: () => void;
}

export function LogsFilters({ filters, metadata, totalCount, onFiltersChange, onResetFilters }: LogsFiltersProps) {
  const updateFilters = onFiltersChange;

  const handleLevelToggle = (level: string, checked: boolean) => {
    const newLevels = checked ? [...filters.levels, level] : filters.levels.filter(l => l !== level);
    updateFilters({ levels: newLevels });
  };

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2">
          <Filter className="h-4 w-4" />
          {__('Filters', 'supercharger')}
        </CardTitle>
      </CardHeader>
      <CardContent>
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
          <div>
            <label className="text-sm font-medium mb-2 block">{__('Levels', 'supercharger')}</label>
            <Popover>
              <PopoverTrigger asChild>
                <Button variant="outline" className="w-full justify-between">
                  {filters.levels.length === 0
                    ? __('All levels', 'supercharger')
                    : /* translators: %d: number of selected log levels */ sprintf(__('%d selected', 'supercharger'), filters.levels.length)}
                  <ChevronDown className="h-4 w-4 opacity-50" />
                </Button>
              </PopoverTrigger>
              <PopoverContent className="w-full p-0" align="start">
                <div className="p-4 space-y-2">
                  {LOG_LEVELS.map(level => (
                    <div key={level} className="flex items-center space-x-2">
                      <Checkbox
                        id={level}
                        checked={filters.levels.includes(level)}
                        onCheckedChange={checked => handleLevelToggle(level, !!checked)}
                      />
                      <label
                        htmlFor={level}
                        className="flex items-center gap-2 text-sm font-medium leading-none peer-disabled:cursor-not-allowed peer-disabled:opacity-70 cursor-pointer"
                      >
                        {LOG_LEVEL_ICONS[level]}
                        {level.charAt(0).toUpperCase() + level.slice(1)}
                      </label>
                    </div>
                  ))}
                </div>
              </PopoverContent>
            </Popover>
          </div>

          <div>
            <label className="text-sm font-medium mb-2 block">{__('Component', 'supercharger')}</label>
            <Select value={filters.component} onValueChange={value => updateFilters({ component: value })}>
              <SelectTrigger>
                <SelectValue placeholder={__('All components', 'supercharger')} />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="all">{__('All components', 'supercharger')}</SelectItem>
                {metadata?.components?.map(component => (
                  <SelectItem key={component} value={component}>
                    {component}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>

          <div>
            <label className="text-sm font-medium mb-2 block">{__('Module', 'supercharger')}</label>
            <Select value={filters.module} onValueChange={value => updateFilters({ module: value })}>
              <SelectTrigger>
                <SelectValue placeholder={__('All modules', 'supercharger')} />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="all">{__('All modules', 'supercharger')}</SelectItem>
                {metadata?.modules?.map(module => (
                  <SelectItem key={module} value={module}>
                    {module}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>

          <div>
            <label className="text-sm font-medium mb-2 block">{__('Search', 'supercharger')}</label>
            <div className="relative">
              <Search className="absolute left-3 top-1/2 transform -translate-y-1/2 text-muted-foreground h-4 w-4" />
              <Input
                placeholder={__('Search messages...', 'supercharger')}
                value={filters.search}
                onChange={e => updateFilters({ search: e.target.value })}
                className="pl-9"
              />
            </div>
          </div>
        </div>

        <div className="flex justify-between items-center">
          <div className="text-sm text-muted-foreground">
            {/* translators: %d: total number of log entries */ sprintf(__('%d total log entries', 'supercharger'), totalCount)}
          </div>
          <Button variant="ghost" size="sm" onClick={onResetFilters}>
            {__('Clear Filters', 'supercharger')}
          </Button>
        </div>
      </CardContent>
    </Card>
  );
}
