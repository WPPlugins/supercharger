// Indexing status summary block
import { __ } from '@wordpress/i18n';

export interface IndexingStats {
  totalIndexable: number;
  totalIndexed: number;
  totalExcluded: number;
  totalSkipped: number;
  unindexed: number;
  skipReasons?: Record<string, number>;
}

interface IndexingStatusProps {
  stats: IndexingStats;
  isRunning?: boolean;
}

export function IndexingStatus({ stats, isRunning = false }: IndexingStatusProps) {
  const hasSkipped = stats.totalSkipped > 0;
  const hasExcluded = stats.totalExcluded > 0;

  // Calculate grid columns: base 3 + optional skipped + optional excluded
  const extraCols = (hasSkipped ? 1 : 0) + (hasExcluded ? 1 : 0);
  // Use static classes for Tailwind (dynamic class names don't work with JIT)
  const gridColsClass =
    extraCols === 0 ? 'md:grid-cols-3' :
    extraCols === 1 ? 'md:grid-cols-4' :
    'md:grid-cols-5';

  return (
    <>
      <div className="flex items-center justify-between">
        <h3 className="text-base font-medium">{__('Indexing Status', 'supercharger')}</h3>
        {isRunning && (
          <span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-brand-100 text-brand-800">
            {__('Processing', 'supercharger')}
          </span>
        )}
      </div>
      <div className={`grid grid-cols-1 ${gridColsClass} gap-4`}>
        <div className="text-center p-4 bg-brand-50 rounded-md">
          <p className="text-2xl font-bold text-brand-600">{stats.totalIndexable}</p>
          <p className="text-sm text-gray-600">{__('Total Indexable', 'supercharger')}</p>
        </div>
        <div className="text-center p-4 bg-green-50 rounded-md">
          <p className="text-2xl font-bold text-green-600">{stats.totalIndexed}</p>
          <p className="text-sm text-gray-600">{__('Indexed', 'supercharger')}</p>
        </div>
        {hasExcluded && (
          <div className="text-center p-4 bg-purple-50 rounded-md">
            <p className="text-2xl font-bold text-purple-600">{stats.totalExcluded}</p>
            <p className="text-sm text-gray-600">{__('Excluded', 'supercharger')}</p>
          </div>
        )}
        {hasSkipped && (
          <div className="text-center p-4 bg-yellow-50 rounded-md">
            <p className="text-2xl font-bold text-yellow-600">{stats.totalSkipped}</p>
            <p className="text-sm text-gray-600">{__('Skipped', 'supercharger')}</p>
          </div>
        )}
        <div className={`text-center p-4 ${stats.unindexed > 0 ? 'bg-orange-50' : 'bg-gray-50'} rounded-md`}>
          <p className={`text-2xl font-bold ${stats.unindexed > 0 ? 'text-orange-600' : 'text-gray-600'}`}>
            {stats.unindexed}
          </p>
          <p className="text-sm text-gray-600">{__('Unindexed', 'supercharger')}</p>
        </div>
      </div>
    </>
  );
}
