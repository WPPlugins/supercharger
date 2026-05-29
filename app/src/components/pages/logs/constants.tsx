import {
  AlertCircle,
  Info,
  AlertTriangle,
  XCircle,
  Settings,
  CheckCircle,
  Bell,
} from 'lucide-react';
import { ReactElement } from 'react';

export const LOG_LEVEL_ICONS: Record<string, ReactElement> = {
  success: <CheckCircle className="h-4 w-4 text-green-500" />,
  info: <Info className="h-4 w-4 text-brand-500" />,
  notice: <Bell className="h-4 w-4 text-yellow-600" />,
  warning: <AlertTriangle className="h-4 w-4 text-yellow-500" />,
  error: <XCircle className="h-4 w-4 text-red-500" />,
  system: <Settings className="h-4 w-4 text-purple-500" />,
  debug: <AlertCircle className="h-4 w-4 text-muted-foreground" />,
};

export const LOG_LEVEL_COLORS = {
  success: 'bg-green-100 text-green-800',
  info: 'bg-brand-50 text-brand-700',
  notice: 'bg-yellow-50 text-yellow-700',
  warning: 'bg-yellow-100 text-yellow-800',
  error: 'bg-red-100 text-red-800',
  system: 'bg-purple-100 text-purple-800',
  debug: 'bg-gray-100 text-gray-800',
};

export const LOG_LEVELS = ['success', 'info', 'warning', 'notice', 'error', 'system', 'debug'];