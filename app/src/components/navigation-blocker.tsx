import { useEffect, useState, useCallback } from 'react';
import { useLocation } from 'react-router-dom';
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { useProcess } from '@/contexts/ProcessContext';
import { __ } from '@wordpress/i18n';

export function NavigationBlocker() {
  const { hasActiveProcess, stopAllProcesses } = useProcess();
  const [showDialog, setShowDialog] = useState(false);
  const [pendingHref, setPendingHref] = useState<string | null>(null);
  const location = useLocation();

  // Intercept link clicks
  useEffect(() => {
    const handleClick = (e: MouseEvent) => {
      if (!hasActiveProcess()) return;

      const target = (e.target as HTMLElement).closest('a[href]');
      if (!target) return;

      const href = target.getAttribute('href');
      if (!href) return;

      // Check if it's a navigation link (starts with #/)
      if (href.startsWith('#/')) {
        const newPath = href.substring(1); // Remove #
        const currentPath = location.pathname;

        // If navigating to a different page
        if (newPath !== currentPath) {
          e.preventDefault();
          e.stopPropagation();
          setPendingHref(newPath);
          setShowDialog(true);
        }
      }
    };

    document.addEventListener('click', handleClick, true);
    return () => document.removeEventListener('click', handleClick, true);
  }, [hasActiveProcess, location.pathname]);

  // Browser unload warning
  useEffect(() => {
    const handleBeforeUnload = (e: BeforeUnloadEvent) => {
      if (hasActiveProcess()) {
        e.preventDefault();
        e.returnValue = __('Process is in progress. Are you sure you want to leave?', 'supercharger');
        return e.returnValue;
      }
    };

    window.addEventListener('beforeunload', handleBeforeUnload);
    return () => window.removeEventListener('beforeunload', handleBeforeUnload);
  }, [hasActiveProcess]);

  const handleConfirm = useCallback(() => {
    if (pendingHref) {
      // Stop all running processes
      stopAllProcesses();

      setShowDialog(false);
      // Allow navigation by programmatically changing hash
      window.location.hash = pendingHref;
      setPendingHref(null);
    }
  }, [pendingHref, stopAllProcesses]);

  const handleCancel = useCallback(() => {
    setShowDialog(false);
    setPendingHref(null);
  }, []);

  return (
    <AlertDialog open={showDialog} onOpenChange={setShowDialog}>
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>{__('Process in Progress', 'supercharger')}</AlertDialogTitle>
          <AlertDialogDescription>
            {__(
              'Indexing or content generation is currently running. If you leave this page, the process will be stopped. Are you sure you want to continue?',
              'supercharger'
            )}
          </AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel onClick={handleCancel}>{__('Stay on Page', 'supercharger')}</AlertDialogCancel>
          <AlertDialogAction onClick={handleConfirm} className="bg-destructive hover:bg-destructive/90">
            {__('Leave Page', 'supercharger')}
          </AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  );
}
