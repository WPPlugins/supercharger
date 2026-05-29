import { Button } from '@/components/ui/button';
import { __, sprintf } from '@wordpress/i18n';

interface LogsPaginationProps {
  currentPage: number;
  totalCount: number;
  perPage: number;
  onPageChange: (page: number) => void;
}

export function LogsPagination({ currentPage, totalCount, perPage, onPageChange }: LogsPaginationProps) {
  const totalPages = Math.ceil(totalCount / perPage);

  if (totalCount <= perPage) {
    return null;
  }

  return (
    <div className="flex justify-center">
      <div className="flex items-center gap-2">
        <Button variant="outline" size="sm" disabled={currentPage === 1} onClick={() => onPageChange(currentPage - 1)}>
          {__('Previous', 'supercharger')}
        </Button>
        <span className="text-sm text-muted-foreground">
          {/* translators: %1$d: current page number, %2$d: total number of pages */ sprintf(__('Page %1$d of %2$d', 'supercharger'), currentPage, totalPages)}
        </span>
        <Button
          variant="outline"
          size="sm"
          disabled={currentPage >= totalPages}
          onClick={() => onPageChange(currentPage + 1)}
        >
          {__('Next', 'supercharger')}
        </Button>
      </div>
    </div>
  );
}
