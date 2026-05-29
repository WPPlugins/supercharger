import React from 'react';
import ReactDOM from 'react-dom/client';
import { HashRouter } from 'react-router-dom';
import App from './App';
import { Provider } from 'react-redux';
import { store } from './store/store';
import { __, setLocaleData } from '@wordpress/i18n';
import './styles/globals.scss';

// Load translations injected by PHP via window.__superchargerI18n
declare global {
  interface Window {
    __superchargerI18n?: Parameters<typeof setLocaleData>[0];
  }
}

if (window.__superchargerI18n) {
  setLocaleData(window.__superchargerI18n, 'supercharger');
}

// Error boundary component
class ErrorBoundary extends React.Component<{ children: React.ReactNode }, { hasError: boolean }> {
  constructor(props: { children: React.ReactNode }) {
    super(props);
    this.state = { hasError: false };
  }

  static getDerivedStateFromError(): { hasError: boolean } {
    return { hasError: true };
  }

  componentDidCatch(error: Error, errorInfo: React.ErrorInfo) {
    console.error('SUPERCHARGER Admin Error:', error, errorInfo);
  }

  render() {
    if (this.state.hasError) {
      return (
        <div style={{ padding: '20px', textAlign: 'center' }}>
          <h2>{__('Something went wrong with Supercharger Admin.', 'supercharger')}</h2>
          <p>{__('Please refresh the page or contact support.', 'supercharger')}</p>
        </div>
      );
    }

    return this.props.children;
  }
}

// Wait for DOM to be ready and check if WordPress admin data is available
function initializeApp() {
  const rootElement = document.getElementById('supercharger-admin-root');

  if (!rootElement) {
    console.error('SUPERCHARGER Admin: Root element not found');
    return;
  }

  try {
    ReactDOM.createRoot(rootElement).render(
      <React.StrictMode>
        <ErrorBoundary>
          <Provider store={store}>
            <HashRouter>
              <App />
            </HashRouter>
          </Provider>
        </ErrorBoundary>
      </React.StrictMode>
    );
    console.log('SUPERCHARGER Admin: React app initialized successfully');
  } catch (error) {
    console.error('SUPERCHARGER Admin: Failed to initialize React app:', error);
  }
}

// Initialize when DOM is ready
if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initializeApp);
} else {
  initializeApp();
}
