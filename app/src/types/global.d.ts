// Global types for WordPress integration

interface SuperchargerAdminData {
  apiUrl: string;
  nonce: string;
  pluginUrl: string;
  adminUrl: string;
  modules?: {
    categories: Record<string, string>;
  };
  currentUser: {
    id: number;
    login: string;
    email: string;
    capabilities: string[];
  };
  urls: {
    terms: string;
    privacy: string;
    upgrade: string;
  };
  newsletter: {
    subscribed: boolean;
  };
}

declare global {
  interface Window {
    superchargerAdmin: SuperchargerAdminData;
  }
}

export {};
