import { Routes, Route, Navigate } from 'react-router-dom';
import { SuperchargerAdminApp } from './components/admin-app';
import { ProcessProvider } from './contexts/ProcessContext';
import { NavigationBlocker } from './components/navigation-blocker';
import { Dashboard } from './components/pages/dashboard';
import { Modules } from './components/pages/modules';
// @PRO_START
import { ProLicense } from './components/pages/pro-license';
// @PRO_END
import { Settings } from './components/pages/settings';
import { Tools } from './components/pages/tools';
import { LogsPage } from './components/pages/logs';
import { Statistics } from './components/pages/statistics';

function App() {
  return (
    <ProcessProvider>
      <NavigationBlocker />
      <SuperchargerAdminApp>
        <Routes>
          <Route path="/dashboard" element={<Dashboard />} />
          <Route path="/modules" element={<Modules />} />
          <Route path="/statistics" element={<Statistics />} />
          {/* @PRO_START */}
          <Route path="/pro-license" element={<ProLicense />} />
          {/* @PRO_END */}
          <Route path="/settings" element={<Settings />} />
          <Route path="/tools" element={<Tools />} />
          <Route path="/logs" element={<LogsPage />} />
          <Route path="/" element={<Navigate to="/dashboard" replace />} />
        </Routes>
      </SuperchargerAdminApp>
    </ProcessProvider>
  );
}

export default App;
