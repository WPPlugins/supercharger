import { useState, useCallback, useEffect } from 'react';
import { IndexingStatus } from '@/components/pages/tools/IndexingStatus';
import { useToast } from '@/components/ui/use-toast';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useProcess } from '@/contexts/ProcessContext';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
  useGetIndexStatsQuery,
  useIndexPostMutation,
  useClearDataMutation,
  useClearSkippedMutation,
  indexingApi,
} from '@/store/api/indexing';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { Progress } from '@/components/ui/progress';
import { PlayIcon, ChevronDownIcon, StopIcon, TrashIcon, BackspaceIcon } from '@heroicons/react/24/outline';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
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

export function IndexingSection() {
  const { toast } = useToast();
  const { indexingState, setIndexingState, indexingStopRef, registerStopCallback, unregisterStopCallback } =
    useProcess();

  const { data: indexStats, refetch } = useGetIndexStatsQuery(undefined, {
    pollingInterval: 30000, // Poll every 30 seconds
  });

  const [indexPost] = useIndexPostMutation();
  const [clearData] = useClearDataMutation();
  const [clearSkipped] = useClearSkippedMutation();
  const [triggerGetNextPost] = indexingApi.useLazyGetNextPostQuery();

  const [showClearDialog, setShowClearDialog] = useState(false);

  // Sync isRunning with context
  const isRunning = indexingState.isRunning;
  const progress = indexingState.progress;
  const currentPost = indexingState.currentPost;
  const indexingType = indexingState.type || 'incremental';

  // Register stop callback
  useEffect(() => {
    const stopCallback = () => {
      indexingStopRef.current = true;
    };

    registerStopCallback('indexing', stopCallback);

    return () => {
      unregisterStopCallback('indexing');
    };
  }, [registerStopCallback, unregisterStopCallback, indexingStopRef]);

  // Warn user when trying to close browser/tab during indexing
  useEffect(() => {
    const handleBeforeUnload = (e: BeforeUnloadEvent) => {
      if (isRunning) {
        e.preventDefault();
        e.returnValue = __('Indexing is in progress. If you leave, the process will stop. Are you sure?', 'supercharger');
        return e.returnValue;
      }
    };

    window.addEventListener('beforeunload', handleBeforeUnload);

    return () => {
      window.removeEventListener('beforeunload', handleBeforeUnload);
    };
  }, [isRunning]);

  // Simple one-post-at-a-time indexing
  const processNextPost = useCallback(
    async (type: 'full' | 'incremental', offset?: number): Promise<boolean> => {
      try {
        // Get next post to index using RTK Query
        const nextPostResult = await triggerGetNextPost({ type, offset }).unwrap();

        if (!nextPostResult.has_more) {
          return false; // No more posts
        }

        const { post_id, post_title } = nextPostResult;

        setIndexingState({ currentPost: post_title || `Post #${post_id}` });

        // Index the post (force=true for full mode, false for incremental)
        const result = await indexPost({ postId: post_id!, force: type === 'full' }).unwrap();

        // Handle structured response with status
        if (result.success && result.data) {
          const { status } = result.data;

          if (status === 'success' || status === 'skipped') {
            // Both success and skipped are OK - continue processing
            return true;
          }

          // Error status - stop processing
          toast({
            title: __('Error', 'supercharger'),
            description: result.data.message || __('Failed to index post', 'supercharger'),
            variant: 'destructive',
          });
          return false;
        }

        return false; // Unexpected response, stop
      } catch (error: any) {
        console.error('Error processing post:', error);
        toast({
          title: __('Error', 'supercharger'),
          description: error?.data?.message || __('Failed to index post', 'supercharger'),
          variant: 'destructive',
        });
        return false; // Error, stop
      }
    },
    [triggerGetNextPost, indexPost, toast, setIndexingState]
  );

  const handleStartIndexing = async (type: 'full' | 'incremental') => {
    if (isRunning) {
      toast({
        title: __('Already Running', 'supercharger'),
        description: __('Indexing is already in progress.', 'supercharger'),
        variant: 'destructive',
      });
      return;
    }

    // Get initial count
    const totalToProcess = type === 'full' ? indexStats?.total_indexable || 0 : indexStats?.unindexed || 0;

    // Check if there's anything to process
    if (totalToProcess === 0) {
      toast({
        title: __('Nothing to Index', 'supercharger'),
        description: type === 'full' ? __('No posts found to index.', 'supercharger') : __('All posts are already indexed.', 'supercharger'),
      });
      return;
    }

    setIndexingState({
      type,
      isRunning: true,
      progress: { processed: 0, total: totalToProcess },
      currentPost: '',
    });
    indexingStopRef.current = false;

    toast({
      title: type === 'full' ? __('Starting Full Indexing', 'supercharger') : __('Starting Incremental Indexing', 'supercharger'),
      /* translators: %d: number of posts to process */
      description: sprintf(__('Processing %d posts...', 'supercharger'), totalToProcess),
    });

    let processedCount = 0;
    let hasMore = true;
    let hasError = false;

    while (hasMore && !indexingStopRef.current) {
      const result = await processNextPost(type, type === 'full' ? processedCount : undefined);

      if (result === true) {
        // Successfully processed
        processedCount++;

        // Update progress in context
        setIndexingState({
          progress: {
            processed: processedCount,
            total: totalToProcess,
          },
        });

        // Small delay between posts
        await new Promise(resolve => setTimeout(resolve, 100));
      } else {
        // No more posts (false) or error occurred
        hasMore = false;
        // Check if it was an error by looking at processedCount
        if (processedCount === 0) {
          hasError = true;
        }
      }
    }

    // Cleanup
    setIndexingState({
      isRunning: false,
      currentPost: '',
    });

    // Refresh stats
    refetch();

    // Show completion message
    if (indexingStopRef.current) {
      toast({
        title: __('Indexing Stopped', 'supercharger'),
        /* translators: %d: number of posts processed before stopping */
        description: sprintf(_n('Processed %d post before stopping.', 'Processed %d posts before stopping.', processedCount, 'supercharger'), processedCount),
      });
    } else if (hasError) {
      // Error already shown by processNextPost, don't show duplicate
    } else if (processedCount === 0) {
      toast({
        title: __('Nothing to Index', 'supercharger'),
        description: type === 'full' ? __('No posts found to index.', 'supercharger') : __('All posts are already indexed.', 'supercharger'),
      });
    } else {
      toast({
        title: __('Indexing Completed', 'supercharger'),
        /* translators: %d: number of posts successfully indexed */
        description: sprintf(_n('Successfully indexed %d post.', 'Successfully indexed %d posts.', processedCount, 'supercharger'), processedCount),
        variant: 'success',
      });
    }
  };

  const handleStopIndexing = () => {
    indexingStopRef.current = true;
    toast({
      title: __('Stopping...', 'supercharger'),
      description: __('Indexing will stop after current post.', 'supercharger'),
    });
  };

  const handleClearData = async () => {
    try {
      const result = await clearData().unwrap();

      if (result.success) {
        toast({
          title: __('Data Cleared', 'supercharger'),
          /* translators: %d: number of vectors removed */
          description: sprintf(__('Removed %d vectors.', 'supercharger'), result.data?.vectors_cleared || 0),
          variant: 'success',
        });
        refetch();
      }
    } catch (error: any) {
      toast({
        title: __('Error', 'supercharger'),
        description: error?.data?.message || __('Failed to clear data', 'supercharger'),
        variant: 'destructive',
      });
    }

    setShowClearDialog(false);
  };

  const handleClearSkipped = async () => {
    try {
      const result = await clearSkipped().unwrap();

      if (result.success) {
        toast({
          title: __('Skipped Posts Cleared', 'supercharger'),
          /* translators: %d: number of skipped posts reset for re-processing */
          description: sprintf(__('Reset %d posts for re-processing.', 'supercharger'), result.data?.skipped_cleared || 0),
          variant: 'success',
        });
        refetch();
      }
    } catch (error: any) {
      toast({
        title: __('Error', 'supercharger'),
        description: error?.data?.message || __('Failed to clear skipped data', 'supercharger'),
        variant: 'destructive',
      });
    }
  };

  const progressPercentage = progress.total > 0 ? Math.round((progress.processed / progress.total) * 100) : 0;

  return (
    <div className="bg-white rounded-lg border border-gray-200 p-6 shadow-sm">
      <h3 className="text-base font-medium mb-4">{__('Content Indexing', 'supercharger')}</h3>

      <div className="space-y-4">
        <div className="flex flex-wrap gap-3 items-center">
          {!isRunning ? (
            <>
              <DropdownMenu>
                <DropdownMenuTrigger asChild>
                  <Button size="sm" variant="outline" className="text-brand border-brand hover:bg-brand hover:text-white">
                    <PlayIcon className="mr-1 h-4 w-4" />
                    {__('Start Indexing', 'supercharger')}
                    <ChevronDownIcon className="ml-2 h-4 w-4" />
                  </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start">
                  <DropdownMenuItem onClick={() => handleStartIndexing('incremental')}>
                    <PlayIcon className="mr-2 h-4 w-4" />
                    {__('Incremental Index', 'supercharger')}
                  </DropdownMenuItem>
                  <DropdownMenuItem onClick={() => handleStartIndexing('full')}>
                    <PlayIcon className="mr-2 h-4 w-4" />
                    {__('Full Index', 'supercharger')}
                  </DropdownMenuItem>
                </DropdownMenuContent>
              </DropdownMenu>

              {/* Only show Clear Skipped button if there are skipped posts */}
              {indexStats && indexStats.total_skipped > 0 && (
                <TooltipProvider>
                  <Tooltip>
                    <TooltipTrigger asChild>
                      <Button
                        size="sm"
                        variant="outline"
                        onClick={handleClearSkipped}
                        className="aspect-square p-0 border-yellow-500 text-yellow-600 hover:bg-yellow-50 hover:text-yellow-700"
                      >
                        <BackspaceIcon className="h-4 w-4" />
                      </Button>
                    </TooltipTrigger>
                    <TooltipContent>
                      <p>{/* translators: %d: number of skipped posts */ sprintf(__('Clear Skipped (%d)', 'supercharger'), indexStats.total_skipped)}</p>
                    </TooltipContent>
                  </Tooltip>
                </TooltipProvider>
              )}

              {/* Only show Clear button if there are indexed posts */}
              {indexStats && indexStats.total_indexed > 0 && (
                <Button
                  size="sm"
                  variant="outline"
                  onClick={() => setShowClearDialog(true)}
                  className="text-destructive border-destructive hover:bg-destructive hover:text-destructive-foreground"
                >
                  <TrashIcon className="mr-1 h-4 w-4" />
                  {__('Clear All Data', 'supercharger')}
                </Button>
              )}
            </>
          ) : (
            <>
              <Button size="sm" variant="destructive" onClick={handleStopIndexing}>
                <StopIcon className="mr-1 h-4 w-4" />
                {__('Stop Indexing', 'supercharger')}
              </Button>
              <span className="text-sm text-brand-600 font-medium">
                {indexingType === 'full' ? __('Full indexing', 'supercharger') : __('Incremental indexing', 'supercharger')} {__('in progress...', 'supercharger')}
              </span>
            </>
          )}
        </div>

        {/* Progress bar */}
        {isRunning && (
          <div className="space-y-2">
            <div className="flex justify-between text-sm">
              <span>
                <span className="font-medium">{__('Processing:', 'supercharger')} </span>
                <span className="text-muted-foreground">{currentPost}</span>
              </span>
              <span>
                {progress.processed} / {progress.total} ({progressPercentage}%)
              </span>
            </div>
            <Progress value={progressPercentage} className="h-2" />
          </div>
        )}

        {indexStats ? (
          <IndexingStatus
            stats={{
              totalIndexable: indexStats.total_indexable || 0,
              totalIndexed: indexStats.total_indexed || 0,
              totalExcluded: indexStats.total_excluded || 0,
              totalSkipped: indexStats.total_skipped || 0,
              unindexed: indexStats.unindexed || 0,
              skipReasons: indexStats.skip_reasons || {},
            }}
            isRunning={isRunning}
          />
        ) : (
          <Skeleton className="h-40 w-full mb-8" />
        )}
      </div>

      {/* Clear data confirmation dialog */}
      <AlertDialog open={showClearDialog} onOpenChange={setShowClearDialog}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>{__('Clear All Indexing Data?', 'supercharger')}</AlertDialogTitle>
            <AlertDialogDescription>
              {__('This will remove all vectors and cached data from the database. This action cannot be undone.', 'supercharger')}
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>{__('Cancel', 'supercharger')}</AlertDialogCancel>
            <AlertDialogAction onClick={handleClearData} className="bg-red-600 hover:bg-red-700">
              {__('Clear All Data', 'supercharger')}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  );
}
