// Recent activity list
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useToast } from '@/components/ui/use-toast';
import { __ } from '@wordpress/i18n';
import {
  CheckCircleIcon,
  ExclamationCircleIcon,
  ExclamationTriangleIcon,
  InformationCircleIcon,
  TrashIcon,
} from '@heroicons/react/24/outline';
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
  useGetIndexingActivityQuery,
  useClearIndexingActivityMutation,
} from '@/store/api/indexing';
import {
  useGetGenerationActivityQuery,
  useClearGenerationActivityMutation,
} from '@/store/api/contentGeneration';

export interface ActivityItem {
  message: string;
  status: 'success' | 'error' | 'warning' | 'info';
  timestamp: string;
  time_ago: string;
}

const statusConfig = {
  success: {
    icon: CheckCircleIcon,
    color: 'text-green-600',
    bgColor: 'bg-green-50',
  },
  error: {
    icon: ExclamationCircleIcon,
    color: 'text-red-600',
    bgColor: 'bg-red-50',
  },
  warning: {
    icon: ExclamationTriangleIcon,
    color: 'text-orange-600',
    bgColor: 'bg-orange-50',
  },
  info: {
    icon: InformationCircleIcon,
    color: 'text-brand-600',
    bgColor: 'bg-brand-50',
  },
};

export function RecentActivity() {
  const { toast } = useToast();

  const { data: indexingActivity } = useGetIndexingActivityQuery();
  const { data: generationActivity } = useGetGenerationActivityQuery();
  const [clearIndexingActivity] = useClearIndexingActivityMutation();
  const [clearGenerationActivity] = useClearGenerationActivityMutation();

  // Combine activities from both indexing and generation
  const combinedActivity: ActivityItem[] = [
    ...(Array.isArray(indexingActivity) ? indexingActivity : []),
    ...(Array.isArray(generationActivity) ? generationActivity : []),
  ]
    .sort((a, b) => {
      // Sort by timestamp descending (newest first)
      const timeA = new Date(a.timestamp).getTime();
      const timeB = new Date(b.timestamp).getTime();
      return timeB - timeA;
    })
    .slice(0, 200); // Keep only 200 most recent

  const safeItems = combinedActivity.length > 0 ? combinedActivity : [];

  const handleClearActivity = async () => {
    try {
      await clearIndexingActivity().unwrap();
      await clearGenerationActivity().unwrap();

      toast({
        title: __('Activity Cleared', 'supercharger'),
        description: __('All recent activity has been cleared successfully.', 'supercharger'),
        variant: 'success',
      });
    } catch (error: any) {
      toast({
        title: __('Error', 'supercharger'),
        description: error?.data?.message || error?.message || __('Failed to clear activity', 'supercharger'),
        variant: 'destructive',
      });
    }
  };

  return (
    <Card className="p-6 shadow-sm rounded-md border border-gray-100">
      <div className="flex items-center justify-between mb-4">
        <h3 className="text-lg font-medium">{__('Recent Activity', 'supercharger')}</h3>
        {safeItems.length > 0 && (
          <AlertDialog>
            <AlertDialogTrigger asChild>
              <Button
                size="sm"
                variant="outline"
                className="text-destructive border-destructive hover:bg-destructive hover:text-destructive-foreground"
              >
                <TrashIcon className="h-4 w-4" />
              </Button>
            </AlertDialogTrigger>
            <AlertDialogContent>
              <AlertDialogHeader>
                <AlertDialogTitle>{__('Clear All Activity?', 'supercharger')}</AlertDialogTitle>
                <AlertDialogDescription>
                  {__('This will permanently delete all recent activity records. This action cannot be undone.', 'supercharger')}
                </AlertDialogDescription>
              </AlertDialogHeader>
              <AlertDialogFooter>
                <AlertDialogCancel>{__('Cancel', 'supercharger')}</AlertDialogCancel>
                <AlertDialogAction
                  onClick={handleClearActivity}
                  className="bg-destructive text-destructive-foreground hover:bg-destructive/90"
                >
                  {__('Clear Activity', 'supercharger')}
                </AlertDialogAction>
              </AlertDialogFooter>
            </AlertDialogContent>
          </AlertDialog>
        )}
      </div>
      <div className="space-y-3 max-h-200 overflow-y-auto">
        {safeItems.length > 0 ? (
          safeItems.map((item, idx) => {
            const config = statusConfig[item.status] || statusConfig.info;
            const Icon = config.icon;

            return (
              <div
                key={idx}
                className={`flex items-start gap-3 p-3 rounded-md ${config.bgColor} ${
                  idx < safeItems.length - 1 ? 'mb-2' : ''
                }`}
              >
                <Icon className={`h-5 w-5 ${config.color} flex-shrink-0 mt-0.5`} />
                <div className="flex-1 min-w-0">
                  <p className="text-sm font-medium text-gray-900">{item.message}</p>
                  <p className="text-xs text-gray-500 mt-1">{item.time_ago}</p>
                </div>
              </div>
            );
          })
        ) : (
          <div className="text-center py-8">
            <InformationCircleIcon className="h-12 w-12 text-gray-300 mx-auto mb-2" />
            <p className="text-sm text-gray-500">{__('No recent activity', 'supercharger')}</p>
          </div>
        )}
      </div>
    </Card>
  );
}
