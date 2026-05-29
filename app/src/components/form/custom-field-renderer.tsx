import { useState, useEffect, useRef } from 'react';
import { Root } from 'react-dom/client';
import { FieldConfig } from '@/types/forms';
import { __ } from '@wordpress/i18n';

interface CustomFieldRendererProps {
  fieldKey: string;
  config: FieldConfig;
  moduleSlug?: string;
}

export function CustomFieldRenderer({ fieldKey, config, moduleSlug }: CustomFieldRendererProps) {
  const [html, setHtml] = useState<string>('');
  const [loading, setLoading] = useState<boolean>(true);
  const [error, setError] = useState<string | null>(null);
  const containerRef = useRef<HTMLDivElement>(null);
  const reactRootRef = useRef<Root | null>(null);

  useEffect(() => {
    const renderCustomField = async () => {
      if (!config.callback) {
        setError(__('No callback specified for custom field', 'supercharger'));
        setLoading(false);
        return;
      }

      // Use provided moduleSlug or extract from URL
      const currentModuleSlug =
        moduleSlug ||
        (() => {
          const urlParams = new URLSearchParams(window.location.search);
          return urlParams.get('module') || 'unknown';
        })();

      try {
        const response = await fetch(`${window.superchargerAdmin.apiUrl}settings/render-custom-field`, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-WP-Nonce': window.superchargerAdmin.nonce,
          },
          body: JSON.stringify({
            module_slug: currentModuleSlug,
            field_key: fieldKey,
            callback: config.callback,
          }),
        });

        if (!response.ok) {
          throw new Error(`HTTP error! status: ${response.status}`);
        }

        const data = await response.json();

        if (data.success && data.data?.html) {
          setHtml(data.data.html);
        } else {
          throw new Error(data.message || 'Failed to render custom field');
        }
      } catch (err) {
        console.error('Error rendering custom field:', err);
        console.error('Debug info:', {
          fieldKey,
          callback: config.callback,
          moduleSlug: currentModuleSlug,
          url: `${window.superchargerAdmin.apiUrl}settings/render-custom-field`,
        });
        setError(err instanceof Error ? err.message : 'Unknown error occurred');
      } finally {
        setLoading(false);
      }
    };

    renderCustomField();
  }, [fieldKey, config.callback, moduleSlug]);

  // Mount React components into custom field HTML
  useEffect(() => {
    if (!html || !containerRef.current) return;

    // Look for generation widget divs
    const widgetDiv = containerRef.current.querySelector('[data-module-slug]') as HTMLElement;
    if (widgetDiv) {
      const moduleSlug = widgetDiv.getAttribute('data-module-slug');
      if (moduleSlug && !reactRootRef.current) {
        // TODO: Support unmounting previous root if moduleSlug changes.
      }
    }

    return () => {
      if (reactRootRef.current) {
        reactRootRef.current.unmount();
        reactRootRef.current = null;
      }
    };
  }, [html]);

  if (loading) {
    return (
      <div className="p-4 bg-gray-50 border rounded-md">
        <div className="animate-pulse">
          <div className="text-sm text-gray-600">{__('Loading custom field...', 'supercharger')}</div>
        </div>
      </div>
    );
  }

  if (error) {
    return (
      <div className="p-4 bg-red-50 border border-red-200 rounded-md">
        <div className="text-sm text-red-600">
          <strong>{__('Error rendering custom field:', 'supercharger')}</strong> {error}
        </div>
        <div className="text-xs text-red-500 mt-1">
          Field: {fieldKey}, Callback: {config.callback || 'undefined'}
        </div>
      </div>
    );
  }

  return <div ref={containerRef} className="custom-field-container" dangerouslySetInnerHTML={{ __html: html }} />;
}
