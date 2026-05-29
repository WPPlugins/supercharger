import { cn } from '@/lib/utils';

interface SpinnerProps {
  className?: string;
  size?: 'sm' | 'md' | 'lg';
}

export function Spinner({ className, size = 'sm' }: SpinnerProps) {
  const sizeClasses = {
    sm: 'h-2.5 w-2.5',
    md: 'h-4 w-4',
    lg: 'h-6 w-6',
  };

  return (
    <div
      className={cn(
        'animate-spin rounded-full border-2 border-current border-t-transparent',
        sizeClasses[size],
        className
      )}
    />
  );
}
