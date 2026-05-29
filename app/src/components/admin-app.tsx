import { ReactNode, useState } from 'react';
import { useLocation } from 'react-router-dom';
import { Navigation } from './navigation';
import { LoadingSpinner } from './ui/loading-spinner';
import { Toaster } from './ui/toaster';

export type Page = 'dashboard' | 'modules' | 'statistics' | 'settings' | 'tools' | 'logs' | 'pro-license';

interface SuperchargerAdminAppProps {
  children: ReactNode;
}

export function SuperchargerAdminApp({ children }: SuperchargerAdminAppProps) {
  const location = useLocation();
  const currentPage = (location.pathname.substring(1) as Page) || 'dashboard';
  const [isLoading] = useState(false);

  return (
    <div className="md:flex bg-gray-50 min-h-screen w-full">
      <Navigation currentPage={currentPage} />

      <main className="flex-1 overflow-auto md:h-[calc(100vh-32px)] md:pt-0 md:pl-0">
        {isLoading ? <LoadingSpinner /> : children}
      </main>

      <Toaster />
    </div>
  );
}
