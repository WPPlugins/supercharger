import { useState, useEffect, useRef, useCallback } from 'react';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Button } from '@/components/ui/button';
import { Tooltip, TooltipTrigger, TooltipContent } from '@/components/ui/tooltip';
import { ArrowDown, Info, Loader2, Monitor, Smartphone, Tablet, Lock } from 'lucide-react';
import { useGetPreviewRenderQuery, useGetPreviewPostsQuery, usePreparePreviewMutation } from '@/store/api/preview';
import { useGetConfigQuery } from '@/store/api/config';
import { __ } from '@wordpress/i18n';
import { cn } from '@/lib/utils';
import { useUpgradeAction } from '@/lib/upgrade';

type PreviewMode = 'design' | 'real';
type AspectRatio = 'desktop' | 'tablet' | 'mobile';

interface DesignPreviewProps {
  modes: string[];
  moduleSlug: string;
  values: Record<string, any>;
  className?: string;
  onPreviewModeChange?: (mode: PreviewMode) => void;
}

const ASPECT_RATIOS: Record<AspectRatio, { width: string; label: () => string; icon: React.ReactNode }> = {
  desktop: { width: '100%', label: () => __('Desktop', 'supercharger'), icon: <Monitor className="w-4 h-4" /> },
  tablet: { width: '768px', label: () => __('Tablet', 'supercharger'), icon: <Tablet className="w-4 h-4" /> },
  mobile: { width: '375px', label: () => __('Mobile', 'supercharger'), icon: <Smartphone className="w-4 h-4" /> },
};

export function DesignPreview({ modes, moduleSlug, values, className, onPreviewModeChange }: DesignPreviewProps) {
  const [previewMode, setPreviewMode] = useState<PreviewMode>('design');
  const [selectedPostId, setSelectedPostId] = useState<number | undefined>(undefined);
  const [designSelectedPostId, setDesignSelectedPostId] = useState<number | undefined>(undefined);
  const [aspectRatio, setAspectRatio] = useState<AspectRatio>('desktop');
  const [previewToken, setPreviewToken] = useState<string | null>(null);
  const [iframeKey, setIframeKey] = useState(0);
  const [isInitialLoad, setIsInitialLoad] = useState(true);
  const [isPreviewReady, setIsPreviewReady] = useState(true);
  const iframeRef = useRef<HTMLIFrameElement>(null);
  const debounceTimerRef = useRef<NodeJS.Timeout | null>(null);
  const previousValuesRef = useRef<string>('');
  const isFirstRenderRef = useRef(true);

  // Get license status
  const { data: config } = useGetConfigQuery();
  const isProUser = config?.license === 'pro';
  const handleUpgrade = useUpgradeAction();

  // Fetch posts for both Design and Real Preview modes
  const { data: postsData } = useGetPreviewPostsQuery({ moduleSlug }, { skip: !moduleSlug });

  // Prepare preview mutation for live preview
  const [preparePreview, { isLoading: isPreparing }] = usePreparePreviewMutation();

  // Fetch preview URL
  const shouldFetchPreview = moduleSlug && (previewMode === 'design' || previewMode === 'real');
  const {
    data: previewData,
    isLoading: isLoadingPreview,
    error,
  } = useGetPreviewRenderQuery(
    {
      moduleSlug,
      mode: previewMode === 'design' ? 'dummy' : 'real',
      postId: previewMode === 'design' ? designSelectedPostId : selectedPostId,
    },
    { skip: !shouldFetchPreview || (previewMode === 'real' && !selectedPostId) }
  );

  // Debounced prepare preview when values change
  const debouncedPreparePreview = useCallback(
    async (newValues: Record<string, any>) => {
      if (!moduleSlug) return;

      try {
        const result = await preparePreview({
          moduleSlug,
          settings: newValues,
        }).unwrap();

        setPreviewToken(result.preview_token);
        // After first load, mark as not initial
        if (isInitialLoad) {
          setIsInitialLoad(false);
        }
        // Force iframe reload by changing key (this triggers isPreviewReady reset via useEffect)
        setIframeKey(prev => prev + 1);
      } catch (err) {
        console.error('Failed to prepare preview:', err);
      }
    },
    [moduleSlug, preparePreview, isInitialLoad]
  );

  // Watch for values changes and trigger debounced preview update
  useEffect(() => {
    const valuesString = JSON.stringify(values);

    // Skip first render - initial preview is loaded by useGetPreviewRenderQuery
    if (isFirstRenderRef.current) {
      isFirstRenderRef.current = false;
      previousValuesRef.current = valuesString;
      return;
    }

    // Skip if values haven't actually changed
    if (valuesString === previousValuesRef.current) {
      return;
    }
    previousValuesRef.current = valuesString;

    // Clear existing timer
    if (debounceTimerRef.current) {
      clearTimeout(debounceTimerRef.current);
    }

    // Debounce the prepare call
    debounceTimerRef.current = setTimeout(() => {
      debouncedPreparePreview(values);
    }, 500);

    return () => {
      if (debounceTimerRef.current) {
        clearTimeout(debounceTimerRef.current);
      }
    };
  }, [values, debouncedPreparePreview]);

  // Auto-select first post when switching to Real Preview
  useEffect(() => {
    if (previewMode === 'real' && postsData?.posts && postsData.posts.length > 0 && !selectedPostId) {
      setSelectedPostId(postsData.posts[0].id);
    }
  }, [previewMode, postsData, selectedPostId]);

  // Reset initial load when switching post or mode (to trigger scroll once)
  useEffect(() => {
    setIsInitialLoad(true);
  }, [selectedPostId, designSelectedPostId, previewMode]);

  // Auto-select first post for Design Preview when posts are available
  useEffect(() => {
    if (previewMode === 'design' && postsData?.posts && postsData.posts.length > 0 && !designSelectedPostId) {
      setDesignSelectedPostId(postsData.posts[0].id);
    }
  }, [previewMode, postsData, designSelectedPostId]);

  // Listen for preview-ready message from iframe (Real Preview)
  useEffect(() => {
    const handleMessage = (event: MessageEvent) => {
      if (event.data && event.data.type === 'preview-ready') {
        setIsPreviewReady(true);
      }
    };

    window.addEventListener('message', handleMessage);
    return () => window.removeEventListener('message', handleMessage);
  }, []);

  // Scroll to module in iframe (smooth = true for button click)
  const scrollToModule = (smooth: boolean = true) => {
    if (iframeRef.current?.contentWindow) {
      iframeRef.current.contentWindow.postMessage({ type: 'scroll-to-module', smooth }, '*');
    }
  };

  // Build preview URL with token and instant_scroll parameter
  const getPreviewUrl = () => {
    if (!previewData?.preview_url) return '';

    let url = previewData.preview_url;
    if (previewToken) {
      const separator = url.includes('?') ? '&' : '?';
      url = `${url}${separator}preview_token=${previewToken}`;
    }
    // Use instant scroll after initial load (when settings change) - no animation
    if (!isInitialLoad && previewMode === 'real') {
      const separator = url.includes('?') ? '&' : '?';
      url = `${url}${separator}instant_scroll=1`;
    }
    return url;
  };

  const hasPosts = postsData?.posts && postsData.posts.length > 0;
  const isLoading = isLoadingPreview || isPreparing;
  // Show loading until preview-ready message received (for Real Preview)
  // or while API is loading (for both modes)
  const showLoading = isLoading || (previewMode === 'real' && !isPreviewReady);
  const previewUrl = getPreviewUrl();

  // Reset preview ready state when iframe key changes (new load)
  useEffect(() => {
    if (previewMode === 'real') {
      setIsPreviewReady(false);
    }
  }, [iframeKey, previewMode]);

  // Determine available modes
  const hasDesignMode = modes.includes('design');
  const hasRealModeConfig = modes.includes('real');
  const hasRealMode = hasRealModeConfig && hasPosts && isProUser;
  const isRealModeLocked = hasRealModeConfig && !isProUser;

  // Notify parent of initial preview mode
  useEffect(() => {
    onPreviewModeChange?.(previewMode);
  }, []);

  if (modes.length === 0) {
    return (
      <div className="p-4 bg-muted rounded-md">
        <p className="text-sm text-muted-foreground">{__('No preview modes configured.', 'supercharger')}</p>
      </div>
    );
  }

  return (
    <div className={cn('flex flex-col', className)}>
      {/* Header with mode tabs, post selector, and controls */}
      <div className="flex items-center justify-between gap-4 pb-3 shrink-0">
        {/* Mode Tabs */}
        {(hasDesignMode || hasRealMode || isRealModeLocked) && (
          <Tabs
            value={previewMode}
            onValueChange={v => {
              const mode = v as PreviewMode;
              // Don't switch to real mode if locked
              if (mode === 'real' && isRealModeLocked) return;
              setPreviewMode(mode);
              onPreviewModeChange?.(mode);
            }}
            className="w-auto shrink-0"
          >
            <TabsList className="h-8">
              {hasDesignMode && (
                <TabsTrigger value="design" className="text-xs px-3 h-7">
                  {__('Design Preview', 'supercharger')}
                </TabsTrigger>
              )}
              {(hasRealMode || isRealModeLocked) && (
                <Tooltip>
                  <TooltipTrigger asChild>
                    {isRealModeLocked ? (
                      <span
                        role="button"
                        tabIndex={0}
                        onClick={handleUpgrade}
                        onKeyDown={e => {
                          if (e.key === 'Enter' || e.key === ' ') {
                            e.preventDefault();
                            handleUpgrade();
                          }
                        }}
                        className="inline-flex items-center gap-1 text-xs px-3 h-7 rounded-md opacity-60 hover:opacity-100 cursor-pointer"
                        aria-label={__('Real Preview is a PRO feature — upgrade to unlock', 'supercharger')}
                      >
                        <Lock className="size-3" />
                        {__('Real Preview', 'supercharger')}
                      </span>
                    ) : (
                      <span>
                        <TabsTrigger value="real" className="text-xs px-3 h-7 gap-1">
                          {__('Real Preview', 'supercharger')}
                        </TabsTrigger>
                      </span>
                    )}
                  </TooltipTrigger>
                  {isRealModeLocked && <TooltipContent>{__('PRO feature — click to upgrade', 'supercharger')}</TooltipContent>}
                </Tooltip>
              )}
            </TabsList>
          </Tabs>
        )}

        {/* Post selector - centered on larger screens */}
        <div className="hidden lg:flex items-center gap-2 flex-1 justify-center max-w-md">
          {previewMode === 'design' && postsData?.posts && postsData.posts.length > 0 && (
            <>
              <label className="text-xs font-medium text-muted-foreground whitespace-nowrap">{__('Post:', 'supercharger')}</label>
              <Select
                value={designSelectedPostId?.toString() || ''}
                onValueChange={value => setDesignSelectedPostId(Number(value))}
              >
                <SelectTrigger className="h-7 text-xs flex-1 focus:ring-0 focus:ring-offset-0">
                  <SelectValue placeholder={__('Choose a post', 'supercharger')} />
                </SelectTrigger>
                <SelectContent>
                  {postsData.posts.map(post => (
                    <SelectItem key={post.id} value={post.id.toString()} className="text-xs">
                      {post.title}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </>
          )}

          {previewMode === 'real' && postsData?.posts && postsData.posts.length > 0 && (
            <>
              <label className="text-xs font-medium text-muted-foreground whitespace-nowrap">{__('Post:', 'supercharger')}</label>
              <Select
                value={selectedPostId?.toString() || ''}
                onValueChange={value => setSelectedPostId(Number(value))}
              >
                <SelectTrigger className="h-7 text-xs flex-1 focus:ring-0 focus:ring-offset-0">
                  <SelectValue placeholder={__('Choose a post', 'supercharger')} />
                </SelectTrigger>
                <SelectContent>
                  {postsData.posts.map(post => (
                    <SelectItem key={post.id} value={post.id.toString()} className="text-xs">
                      {post.title}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              <Button
                size="sm"
                variant="outline"
                onClick={() => scrollToModule(true)}
                className="h-7 gap-1 text-xs whitespace-nowrap"
              >
                <ArrowDown className="w-3 h-3" />
                Scroll
              </Button>
            </>
          )}

          {previewMode === 'design' && (!postsData?.posts || postsData.posts.length === 0) && (
            <span className="inline-flex items-center gap-1.5 text-xs text-muted-foreground bg-muted/50 px-2.5 py-1 rounded-md">
              <Info className="w-3 h-3" />
              {__('Using dummy data for preview', 'supercharger')}
            </span>
          )}
        </div>

        {/* Aspect Ratio and Color Scheme Controls */}
        <div className="flex items-center gap-1 shrink-0">
          {Object.entries(ASPECT_RATIOS).map(([key, { label, icon }]) => (
            <Button
              key={key}
              variant={aspectRatio === key ? 'secondary' : 'ghost'}
              size="sm"
              className="h-7 w-7 p-0"
              onClick={() => setAspectRatio(key as AspectRatio)}
              title={label()}
            >
              {icon}
            </Button>
          ))}

        </div>
      </div>

      {/* Post selector - visible on mobile only */}
      <div className="flex lg:hidden items-center gap-2 pb-3">
        {previewMode === 'design' && postsData?.posts && postsData.posts.length > 0 && (
          <>
            <label className="text-xs font-medium text-muted-foreground whitespace-nowrap">Post:</label>
            <Select
              value={designSelectedPostId?.toString() || ''}
              onValueChange={value => setDesignSelectedPostId(Number(value))}
            >
              <SelectTrigger className="h-7 text-xs flex-1 focus:ring-0 focus:ring-offset-0">
                <SelectValue placeholder={__('Choose a post', 'supercharger')} />
              </SelectTrigger>
              <SelectContent>
                {postsData.posts.map(post => (
                  <SelectItem key={post.id} value={post.id.toString()} className="text-xs">
                    {post.title}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </>
        )}

        {previewMode === 'real' && postsData?.posts && postsData.posts.length > 0 && (
          <>
            <label className="text-xs font-medium text-muted-foreground whitespace-nowrap">Post:</label>
            <Select value={selectedPostId?.toString() || ''} onValueChange={value => setSelectedPostId(Number(value))}>
              <SelectTrigger className="h-7 text-xs flex-1 focus:ring-0 focus:ring-offset-0">
                <SelectValue placeholder={__('Choose a post', 'supercharger')} />
              </SelectTrigger>
              <SelectContent>
                {postsData.posts.map(post => (
                  <SelectItem key={post.id} value={post.id.toString()} className="text-xs">
                    {post.title}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            <Button
              size="sm"
              variant="outline"
              onClick={() => scrollToModule(true)}
              className="h-7 gap-1 text-xs whitespace-nowrap"
            >
              <ArrowDown className="w-3 h-3" />
              {__('Scroll', 'supercharger')}
            </Button>
          </>
        )}

        {previewMode === 'design' && (!postsData?.posts || postsData.posts.length === 0) && (
          <span className="inline-flex items-center gap-1.5 text-xs text-muted-foreground bg-muted/50 px-2.5 py-1 rounded-md">
            <Info className="w-3 h-3" />
            Using dummy data for preview
          </span>
        )}
      </div>

      {/* Preview iframe container - fills available height */}
      <div className="flex justify-center bg-muted/30 border flex-1 min-h-0">
        <div
          className="bg-white transition-all duration-300 relative h-full"
          style={{
            width: ASPECT_RATIOS[aspectRatio].width,
            maxWidth: '100%',
          }}
        >
          {/* Single unified loader */}
          {showLoading && (
            <div className="absolute inset-0 flex items-center justify-center bg-background z-10">
              <Loader2 className="h-6 w-6 animate-spin text-muted-foreground" />
            </div>
          )}

          {error && (
            <div className="absolute inset-0 flex items-center justify-center">
              <p className="text-sm text-destructive">{__('Error loading preview', 'supercharger')}</p>
            </div>
          )}

          {!error && previewUrl && (
            <iframe
              key={iframeKey}
              ref={iframeRef}
              src={previewUrl}
              className={cn('w-full h-full border-0', showLoading && 'invisible')}
              title={`Preview: ${moduleSlug}`}
              sandbox="allow-same-origin allow-scripts allow-forms"
            />
          )}

          {!showLoading && !error && !previewUrl && (
            <div className="absolute inset-0 flex items-center justify-center">
              <p className="text-sm text-muted-foreground">
                {previewMode === 'real' ? __('Select a post to preview', 'supercharger') : __('No preview available', 'supercharger')}
              </p>
            </div>
          )}
        </div>
      </div>
    </div>
  );
}
