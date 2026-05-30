import { useCallback, useEffect } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Progress } from '@/components/ui/progress';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/components/ui/use-toast';
import { useProcess } from '@/contexts/ProcessContext';
import { Badge } from '@/components/ui/badge';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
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
  useGetGenerationStatsQuery,
  useGenerateForPostMutation,
  useClearContentMutation,
  useClearGenerationSkippedMutation,
  contentGenerationApi,
} from '@/store/api/contentGeneration';
import {
  SparklesIcon,
  PlayIcon,
  TrashIcon,
  ChevronDownIcon,
  StopIcon,
  BackspaceIcon,
  RectangleStackIcon,
  CheckCircleIcon,
  BoltIcon,
} from '@heroicons/react/24/outline';

interface ContentGenerationSectionProps {
  moduleSlug?: string; // If provided, show only this module's generation controls
}

export function ContentGenerationSection({ moduleSlug }: ContentGenerationSectionProps = {}) {
  const { toast } = useToast();
  const { generationState, setGenerationState, generationStopRef, registerStopCallback, unregisterStopCallback } =
    useProcess();
  const {
    data: stats,
    isLoading: statsLoading,
    refetch: refetchStats,
  } = useGetGenerationStatsQuery(undefined, {
    pollingInterval: 60000, // Poll every 60 seconds
  });

  const [generatePost] = useGenerateForPostMutation();
  const [clearContent] = useClearContentMutation();
  const [clearSkipped] = useClearGenerationSkippedMutation();
  const [triggerGetNextPost] = contentGenerationApi.useLazyGetNextPostQuery();

  // Sync state with context
  const isRunning = generationState.isRunning;
  const progress = generationState.progress;
  const currentPost = generationState.currentPost;
  const runningModuleSlug = generationState.moduleSlug;

  // Register stop callback
  useEffect(() => {
    const stopCallback = () => {
      generationStopRef.current = true;
    };

    registerStopCallback('generation', stopCallback);

    return () => {
      unregisterStopCallback('generation');
    };
  }, [registerStopCallback, unregisterStopCallback, generationStopRef]);

  // Warn user when trying to close browser/tab during generation
  useEffect(() => {
    const handleBeforeUnload = (e: BeforeUnloadEvent) => {
      if (isRunning) {
        e.preventDefault();
        e.returnValue = __('Content generation is in progress. If you leave, the process will stop. Are you sure?', 'supercharger');
        return e.returnValue;
      }
    };

    window.addEventListener('beforeunload', handleBeforeUnload);

    return () => {
      window.removeEventListener('beforeunload', handleBeforeUnload);
    };
  }, [isRunning]);

  // Process next post one at a time
  const processNextPost = useCallback(
    async (type: 'full' | 'incremental', offset?: number, moduleSlug?: string): Promise<boolean> => {
      try {
        const nextPostResult = await triggerGetNextPost({ type, offset, module_slug: moduleSlug });

        if (!nextPostResult.data?.has_more) {
          return false;
        }

        const { post_id, post_title } = nextPostResult.data;
        setGenerationState({ currentPost: post_title || `Post #${post_id}` });

        const result = await generatePost({
          id: post_id!,
          force: type === 'full',
          module_slug: moduleSlug,
        }).unwrap();

        if (result.success) {
          // Return success status for counting
          return result.generated ? true : true; // Continue even if skipped
        }

        // Only stop on actual error
        return false;
      } catch (error: any) {
        console.error('Error processing post:', error);
        toast({
          title: __('Error', 'supercharger'),
          description: error?.data?.message || __('Failed to generate content', 'supercharger'),
          variant: 'destructive',
        });
        return false;
      }
    },
    [triggerGetNextPost, generatePost, toast, setGenerationState]
  );

  const handleStartGeneration = async (moduleSlug?: string, force: boolean = false) => {
    if (isRunning) {
      toast({
        title: __('Already Running', 'supercharger'),
        description: __('Generation is already in progress.', 'supercharger'),
        variant: 'destructive',
      });
      return;
    }

    setGenerationState({
      isRunning: true,
      progress: { processed: 0, total: stats?.total_posts || 0 },
      currentPost: '',
      moduleSlug: moduleSlug,
    });
    generationStopRef.current = false;

    const type: 'full' | 'incremental' = force ? 'full' : 'incremental';

    // Check if there are posts to process before starting
    const firstPostCheck = await triggerGetNextPost({ type, offset: 0, module_slug: moduleSlug });

    if (!firstPostCheck.data?.has_more) {
      setGenerationState({ isRunning: false });
      toast({
        title: __('Nothing to Generate', 'supercharger'),
        description:
          type === 'full' ? __('No posts found to generate.', 'supercharger') : __('All content is already up to date.', 'supercharger'),
      });
      return;
    }

    toast({
      title: __('Generation Started', 'supercharger'),
      description: force ? __('Starting full content generation...', 'supercharger') : __('Starting incremental content generation...', 'supercharger'),
    });

    let processedCount = 0;
    let hasMore = true;
    let hasError = false;

    while (hasMore && !generationStopRef.current) {
      // For incremental: always use offset=0 because processed posts are removed from the list
      // For full: use incrementing offset because all posts stay in the list
      const offset = type === 'full' ? processedCount : 0;

      const result = await processNextPost(type, offset, moduleSlug);

      if (result === true) {
        processedCount++;

        // Update progress in context
        setGenerationState({
          progress: {
            processed: processedCount,
            total: stats?.total_posts || 0,
          },
        });

        await new Promise(resolve => setTimeout(resolve, 100));
      } else {
        hasMore = false;
        if (processedCount === 0) {
          hasError = true;
        }
      }
    }

    setGenerationState({
      isRunning: false,
      currentPost: '',
      moduleSlug: undefined,
    });
    refetchStats();

    if (generationStopRef.current) {
      toast({
        title: __('Generation Stopped', 'supercharger'),
        /* translators: %d: number of posts processed before stopping */
        description: sprintf(_n('Processed %d post before stopping.', 'Processed %d posts before stopping.', processedCount, 'supercharger'), processedCount),
      });
    } else if (hasError) {
      // Error already shown
    } else if (processedCount === 0) {
      toast({
        title: __('Nothing to Generate', 'supercharger'),
        description: type === 'full' ? __('No posts found to generate.', 'supercharger') : __('All content is already generated.', 'supercharger'),
      });
    } else {
      toast({
        title: __('Generation Complete', 'supercharger'),
        /* translators: %d: number of posts successfully processed */
        description: sprintf(_n('Successfully processed %d post.', 'Successfully processed %d posts.', processedCount, 'supercharger'), processedCount),
        variant: 'success',
      });
    }
  };

  const handleStopGeneration = () => {
    generationStopRef.current = true;
    toast({
      title: __('Stopping...', 'supercharger'),
      description: __('Generation will stop after current post.', 'supercharger'),
    });
  };

  const handleClearContent = async (moduleSlug?: string) => {
    try {
      toast({
        title: __('Clearing Content', 'supercharger'),
        description: __('Starting content clearing...', 'supercharger'),
      });

      const result = await clearContent({
        module_slug: moduleSlug,
        confirm: true,
      }).unwrap();

      toast({
        title: __('Content Cleared', 'supercharger'),
        variant: 'success',
        /* translators: %d: number of content records cleared */
        description: sprintf(_n('Successfully cleared %d content record.', 'Successfully cleared %d content records.', result.cleared_count, 'supercharger'), result.cleared_count),
      });

      refetchStats();
    } catch (error: any) {
      toast({
        variant: 'destructive',
        title: __('Error', 'supercharger'),
        description: error?.data?.message || error?.message || __('Failed to clear content', 'supercharger'),
      });
    }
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
        refetchStats();
      }
    } catch (error: any) {
      toast({
        title: __('Error', 'supercharger'),
        description: error?.data?.message || __('Failed to clear skipped data', 'supercharger'),
        variant: 'destructive',
      });
    }
  };

  if (statsLoading) {
    return (
      <div className="space-y-4">
        <Skeleton className="h-32 w-full" />
        <Skeleton className="h-64 w-full" />
      </div>
    );
  }

  // translators: %d: number of skipped posts
  const clearSkippedLabel = sprintf(__('Clear Skipped (%d)', 'supercharger'), stats?.skipped_posts ?? 0);

  // Filter modules if moduleSlug is provided
  const filteredModules = moduleSlug
    ? stats?.modules && moduleSlug in stats.modules
      ? { [moduleSlug]: stats.modules[moduleSlug] }
      : {}
    : stats?.modules || {};

  const totalTasks = Object.values(filteredModules).reduce(
    (total, module) => total + Object.keys(module.tasks).length,
    0
  );
  const totalRecords = totalTasks * (stats?.total_posts || 0);
  const generatedRecords = Object.values(filteredModules).reduce(
    (total, module) =>
      total + Object.values(module.tasks).reduce((taskTotal, task) => taskTotal + task.generated_count, 0),
    0
  );
  const completionPercent = totalRecords > 0 ? ((generatedRecords / totalRecords) * 100).toFixed(1) : '0';

  // Single module mode - simplified UI
  if (moduleSlug) {
    const moduleData = filteredModules[moduleSlug];
    if (!moduleData) {
      return (
        <Card className="p-6 bg-white rounded-lg border border-gray-200 shadow-sm">
          <p className="text-sm text-muted-foreground">{__('Module not found or has no generation tasks.', 'supercharger')}</p>
        </Card>
      );
    }

    const hasGeneratedContent = Object.values(moduleData.tasks).some(task => task.generated_count > 0);

    return (
      <Card className="p-6 bg-white rounded-lg border border-gray-200 shadow-sm">
        <div className="space-y-4">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <h3 className="text-base font-medium">{__('Content Generation', 'supercharger')}</h3>
            <div className="flex flex-wrap gap-2">
              {!isRunning ? (
                <>
                  <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                      <Button size="sm" variant="outline" disabled={isRunning}>
                        <PlayIcon className="mr-1 h-4 w-4" />
                        {__('Generate', 'supercharger')}
                        <ChevronDownIcon className="ml-1 h-4 w-4" />
                      </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="start">
                      <DropdownMenuItem onClick={() => handleStartGeneration(moduleSlug, false)}>
                        <PlayIcon className="mr-1 h-4 w-4" />
                        {__('Incremental Generation', 'supercharger')}
                      </DropdownMenuItem>
                      <DropdownMenuItem onClick={() => handleStartGeneration(moduleSlug, true)}>
                        <PlayIcon className="mr-1 h-4 w-4" />
                        {__('Full Generation', 'supercharger')}
                      </DropdownMenuItem>
                    </DropdownMenuContent>
                  </DropdownMenu>

                  {hasGeneratedContent && (
                    <AlertDialog>
                      <AlertDialogTrigger asChild>
                        <Button
                          size="sm"
                          variant="outline"
                          disabled={isRunning}
                          className="text-destructive border-destructive hover:bg-destructive hover:text-destructive-foreground"
                        >
                          <TrashIcon className="mr-2 h-4 w-4" />
                          {__('Clear', 'supercharger')}
                        </Button>
                      </AlertDialogTrigger>
                      <AlertDialogContent>
                        <AlertDialogHeader>
                          <AlertDialogTitle>{__('Clear Module Content?', 'supercharger')}</AlertDialogTitle>
                          <AlertDialogDescription>
                            {__('This will permanently delete all generated content for this module. This action cannot be undone.', 'supercharger')}
                          </AlertDialogDescription>
                        </AlertDialogHeader>
                        <AlertDialogFooter>
                          <AlertDialogCancel>{__('Cancel', 'supercharger')}</AlertDialogCancel>
                          <AlertDialogAction
                            onClick={() => handleClearContent(moduleSlug)}
                            className="bg-destructive text-destructive-foreground hover:bg-destructive/90"
                          >
                            {__('Clear Module Content', 'supercharger')}
                          </AlertDialogAction>
                        </AlertDialogFooter>
                      </AlertDialogContent>
                    </AlertDialog>
                  )}
                </>
              ) : (
                <Button
                  size="sm"
                  variant="destructive"
                  onClick={handleStopGeneration}
                  disabled={runningModuleSlug !== moduleSlug}
                >
                  <StopIcon className="mr-1 h-4 w-4" />
                  {__('Stop Generation', 'supercharger')}
                </Button>
              )}
            </div>
          </div>{' '}
          {isRunning && (
            <div className="space-y-2">
              <div className="flex justify-between text-sm">
                <span>
                  <span className="font-medium">{__('Processing:', 'supercharger')} </span>
                  <span className="text-muted-foreground">{currentPost}</span>
                </span>
                <span>
                  {progress.processed} / {progress.total} (
                  {((progress.processed / (progress.total || 1)) * 100).toFixed(0)}%)
                </span>
              </div>
              <Progress value={(progress.processed / (progress.total || 1)) * 100} className="h-1.5" />
            </div>
          )}
          <div className="space-y-2">
            {Object.entries(moduleData.tasks).map(([taskId, taskData]) => {
              const taskProgress =
                stats?.total_posts && stats.total_posts > 0 ? (taskData.generated_count / stats.total_posts) * 100 : 0;

              return (
                <div key={taskId} className="flex items-center justify-between text-sm">
                  <div className="flex items-center gap-2">
                    <span className="text-muted-foreground">{taskData.title}</span>
                    <Badge variant={taskData.generated_count > 0 ? 'default' : 'secondary'}>
                      {taskData.generated_count}/{stats?.total_posts || 0}
                    </Badge>
                  </div>
                  <div className="flex items-center gap-2">
                    <Progress value={taskProgress} className="h-2 w-[4rem]" />
                    <span className="text-xs text-muted-foreground w-12 text-right">{taskProgress.toFixed(0)}%</span>
                  </div>
                </div>
              );
            })}
          </div>
        </div>
      </Card>
    );
  }

  // Full mode - all modules
  return (
    <Card className="p-6 rounded-lg border border-gray-100">
      <h3 className="text-base font-medium">{__('Content Generation', 'supercharger')}</h3>

      <div className="space-y-6">
        {/* Overview Stats */}
        <div className="grid gap-4 md:grid-cols-4">
          <Card>
            <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
              <CardTitle className="text-sm text-gray-500 font-normal">{__('Total Posts', 'supercharger')}</CardTitle>
              <RectangleStackIcon className="w-6 h-6 text-gray-400" />
            </CardHeader>
            <CardContent>
              <div className="text-2xl font-bold">
                {stats?.total_posts || 0}
                {((stats?.skipped_posts || 0) > 0 || (stats?.excluded_posts || 0) > 0) && (
                  <span className="text-base font-normal ml-2">
                    (
                    {(stats?.skipped_posts || 0) > 0 && (
                      <TooltipProvider>
                        <Tooltip>
                          <TooltipTrigger asChild>
                            <span className="text-yellow-600 cursor-help">+{stats?.skipped_posts}</span>
                          </TooltipTrigger>
                          <TooltipContent>
                            <p>{__('Skipped posts', 'supercharger')}</p>
                          </TooltipContent>
                        </Tooltip>
                      </TooltipProvider>
                    )}
                    {(stats?.skipped_posts || 0) > 0 && (stats?.excluded_posts || 0) > 0 && (
                      <span className="text-muted-foreground mx-1">/</span>
                    )}
                    {(stats?.excluded_posts || 0) > 0 && (
                      <TooltipProvider>
                        <Tooltip>
                          <TooltipTrigger asChild>
                            <span className="text-purple-600 cursor-help">+{stats?.excluded_posts}</span>
                          </TooltipTrigger>
                          <TooltipContent>
                            <p>{__('Excluded posts', 'supercharger')}</p>
                          </TooltipContent>
                        </Tooltip>
                      </TooltipProvider>
                    )}
                    )
                  </span>
                )}
              </div>
              <p className="text-xs text-gray-500">{__('Posts available for generation', 'supercharger')}</p>
            </CardContent>
          </Card>

          <Card>
            <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
              <CardTitle className="text-sm text-gray-500 font-normal">{__('Generated Records', 'supercharger')}</CardTitle>
              <SparklesIcon className="w-6 h-6 text-gray-400" />
            </CardHeader>
            <CardContent>
              <div className="text-2xl font-bold">
                {generatedRecords}/{totalRecords}
              </div>
              <p className="text-xs text-gray-500">{__('Generation records completed', 'supercharger')}</p>
            </CardContent>
          </Card>

          <Card>
            <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
              <CardTitle className="text-sm text-gray-500 font-normal">{__('Completion', 'supercharger')}</CardTitle>
              <CheckCircleIcon className="w-6 h-6 text-gray-400" />
            </CardHeader>
            <CardContent>
              <div className="text-2xl font-bold">{completionPercent}%</div>
              <p className="text-xs text-gray-500">{__('Overall progress by records', 'supercharger')}</p>
            </CardContent>
          </Card>

          <Card>
            <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
              <CardTitle className="text-sm text-gray-500 font-normal">{__('Actions', 'supercharger')}</CardTitle>
              <BoltIcon className="w-6 h-6 text-gray-400" />
            </CardHeader>
            <CardContent className="space-y-3 mt-auto">
              <div className="flex gap-2">
                {!isRunning ? (
                  <>
                    <DropdownMenu>
                      <DropdownMenuTrigger asChild>
                        <Button
                          size="sm"
                          variant="outline"
                          disabled={isRunning}
                          className="flex-1 text-brand border-brand hover:bg-brand hover:text-white"
                        >
                          <PlayIcon className="mr-1 h-4 w-4" />
                          {__('Generate All', 'supercharger')}
                          <ChevronDownIcon className="ml-1 h-4 w-4" />
                        </Button>
                      </DropdownMenuTrigger>
                      <DropdownMenuContent align="start">
                        <DropdownMenuItem onClick={() => handleStartGeneration(undefined, false)}>
                          <PlayIcon className="mr-1 h-4 w-4" />
                          {__('Incremental Generation', 'supercharger')}
                        </DropdownMenuItem>
                        <DropdownMenuItem onClick={() => handleStartGeneration(undefined, true)}>
                          <PlayIcon className="mr-1 h-4 w-4" />
                          {__('Full Generation', 'supercharger')}
                        </DropdownMenuItem>
                      </DropdownMenuContent>
                    </DropdownMenu>

                    {(stats?.skipped_posts || 0) > 0 && (
                      <TooltipProvider>
                        <Tooltip>
                          <TooltipTrigger asChild>
                            <Button
                              variant="outline"
                              disabled={isRunning}
                              className="aspect-square p-0 border-yellow-500 text-yellow-600 hover:bg-yellow-50 hover:text-yellow-700"
                              size="sm"
                              onClick={handleClearSkipped}
                            >
                              <BackspaceIcon className="h-4 w-4" />
                            </Button>
                          </TooltipTrigger>
                          <TooltipContent>
                            <p>{clearSkippedLabel}</p>
                          </TooltipContent>
                        </Tooltip>
                      </TooltipProvider>
                    )}

                    {generatedRecords > 0 && (
                      <TooltipProvider>
                        <AlertDialog>
                          <Tooltip>
                            <TooltipTrigger asChild>
                              <AlertDialogTrigger asChild>
                                <Button
                                  variant="outline"
                                  disabled={isRunning}
                                  className="aspect-square p-0 text-destructive border-destructive hover:bg-destructive hover:text-destructive-foreground"
                                  size="sm"
                                >
                                  <TrashIcon className="h-4 w-4" />
                                </Button>
                              </AlertDialogTrigger>
                            </TooltipTrigger>
                            <TooltipContent>
                              <p>{__('Clear All', 'supercharger')}</p>
                            </TooltipContent>
                          </Tooltip>
                          <AlertDialogContent>
                            <AlertDialogHeader>
                              <AlertDialogTitle>{__('Clear All Generated Content?', 'supercharger')}</AlertDialogTitle>
                              <AlertDialogDescription>
                                {/* translators: %d: number of content records to be deleted */ sprintf(__('This will permanently delete all generated content (%d records). This action cannot be undone.', 'supercharger'), generatedRecords)}
                              </AlertDialogDescription>
                            </AlertDialogHeader>
                            <AlertDialogFooter>
                              <AlertDialogCancel>{__('Cancel', 'supercharger')}</AlertDialogCancel>
                              <AlertDialogAction
                                onClick={() => handleClearContent()}
                                className="bg-destructive text-destructive-foreground hover:bg-destructive/90"
                              >
                                {__('Clear All Content', 'supercharger')}
                              </AlertDialogAction>
                            </AlertDialogFooter>
                          </AlertDialogContent>
                        </AlertDialog>
                      </TooltipProvider>
                    )}
                  </>
                ) : (
                  <Button
                    size="sm"
                    variant="destructive"
                    onClick={handleStopGeneration}
                    className="flex-1"
                    disabled={runningModuleSlug !== undefined}
                  >
                    <StopIcon className="mr-1 h-4 w-4" />
                    {__('Stop Generation', 'supercharger')}
                  </Button>
                )}
              </div>
            </CardContent>
          </Card>
        </div>

        {/* Progress during generation */}
        {isRunning && (
          <div className="space-y-2">
            <div className="flex justify-between text-sm">
              <span>
                <span className="font-medium">{__('Processing:', 'supercharger')} </span>
                <span className="text-muted-foreground">{currentPost}</span>
              </span>
              <span>
                {progress.processed} / {progress.total} (
                {((progress.processed / (progress.total || 1)) * 100).toFixed(0)}%)
              </span>
            </div>
            <Progress value={(progress.processed / (progress.total || 1)) * 100} className="h-1.5" />
          </div>
        )}

        {/* Modules and Tasks */}
        <div className="space-y-4">
          <h3 className="text-base font-medium">{__('Generation Tasks by Module', 'supercharger')}</h3>

          <div className="text-sm text-muted-foreground">
            {/* translators: %1$d: number of modules, %2$d: number of registered tasks */ sprintf(__('%1$d modules with %2$d tasks registered', 'supercharger'), stats?.total_modules || 0, stats?.total_tasks || 0)}
          </div>

          <div className="grid grid-cols-1 xl:grid-cols-2 gap-4">
            {stats?.modules &&
              Object.entries(stats.modules).map(([moduleSlug, moduleData]) => {
                const hasGeneratedContent = Object.values(moduleData.tasks).some(task => task.generated_count > 0);

                return (
                  <div key={moduleSlug} className="rounded-lg border p-4 flex flex-col gap-3">
                    <div className="flex items-center justify-between">
                      <h3 className="text-sm font-medium capitalize">{moduleData.title}</h3>
                      <div className="flex gap-2">
                        {!isRunning ? (
                          <>
                            <DropdownMenu>
                              <DropdownMenuTrigger asChild>
                                <Button size="sm" variant="outline" disabled={isRunning}>
                                  <PlayIcon className="mr-1 h-4 w-4" />
                                  {__('Generate', 'supercharger')}
                                  <ChevronDownIcon className="ml-1 h-4 w-4" />
                                </Button>
                              </DropdownMenuTrigger>
                              <DropdownMenuContent align="start">
                                <DropdownMenuItem onClick={() => handleStartGeneration(moduleSlug, false)}>
                                  <PlayIcon className="mr-1 h-4 w-4" />
                                  {__('Incremental Generation', 'supercharger')}
                                </DropdownMenuItem>
                                <DropdownMenuItem onClick={() => handleStartGeneration(moduleSlug, true)}>
                                  <PlayIcon className="mr-1 h-4 w-4" />
                                  {__('Full Generation', 'supercharger')}
                                </DropdownMenuItem>
                              </DropdownMenuContent>
                            </DropdownMenu>

                            {hasGeneratedContent && (
                              <AlertDialog>
                                <AlertDialogTrigger asChild>
                                  <Button
                                    size="sm"
                                    variant="outline"
                                    disabled={isRunning}
                                    className="text-destructive border-destructive hover:bg-destructive hover:text-destructive-foreground"
                                  >
                                    <TrashIcon className="mr-2 h-4 w-4" />
                                    {__('Clear', 'supercharger')}
                                  </Button>
                                </AlertDialogTrigger>
                                <AlertDialogContent>
                                  <AlertDialogHeader>
                                    <AlertDialogTitle>{__('Clear Module Content?', 'supercharger')}</AlertDialogTitle>
                                    <AlertDialogDescription>
                                      {/* translators: %s: module title/name */ sprintf(__('This will permanently delete all generated content for the "%s" module. This action cannot be undone.', 'supercharger'), moduleData.title)}
                                    </AlertDialogDescription>
                                  </AlertDialogHeader>
                                  <AlertDialogFooter>
                                    <AlertDialogCancel>{__('Cancel', 'supercharger')}</AlertDialogCancel>
                                    <AlertDialogAction
                                      onClick={() => handleClearContent(moduleSlug)}
                                      className="bg-destructive text-destructive-foreground hover:bg-destructive/90"
                                    >
                                      {__('Clear Module Content', 'supercharger')}
                                    </AlertDialogAction>
                                  </AlertDialogFooter>
                                </AlertDialogContent>
                              </AlertDialog>
                            )}
                          </>
                        ) : (
                          <Button
                            size="sm"
                            variant="destructive"
                            onClick={handleStopGeneration}
                            disabled={runningModuleSlug !== moduleSlug}
                          >
                            <StopIcon className="mr-1 h-4 w-4" />
                            {__('Stop', 'supercharger')}
                          </Button>
                        )}
                      </div>
                    </div>

                    <div className="space-y-2 mt-auto">
                      {Object.entries(moduleData.tasks).map(([taskId, taskData]) => {
                        const taskProgress =
                          stats.total_posts > 0 ? (taskData.generated_count / stats.total_posts) * 100 : 0;

                        return (
                          <div key={taskId} className="flex items-center justify-between text-sm">
                            <div className="flex items-center gap-2">
                              <span className="text-muted-foreground">{taskData.title}</span>
                              <Badge variant={taskData.generated_count > 0 ? 'default' : 'secondary'}>
                                {taskData.generated_count}/{stats.total_posts}
                              </Badge>
                            </div>
                            <div className="flex items-center gap-2">
                              <Progress value={taskProgress} className="h-2 w-[4rem]" />
                              <span className="text-xs text-muted-foreground w-12 text-right">
                                {taskProgress.toFixed(0)}%
                              </span>
                            </div>
                          </div>
                        );
                      })}
                    </div>
                  </div>
                );
              })}

            {(!stats?.modules || Object.keys(stats.modules).length === 0) && (
              <div className="text-center py-8 text-muted-foreground">
                <SparklesIcon className="mx-auto h-12 w-12 mb-2 opacity-20" />
                <p>{__('No generation tasks registered yet', 'supercharger')}</p>
                <p className="text-sm">{__('Modules will appear here once they register generation tasks', 'supercharger')}</p>
              </div>
            )}
          </div>
        </div>
      </div>
    </Card>
  );
}
