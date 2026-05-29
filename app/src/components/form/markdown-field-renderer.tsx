import { useState, useEffect } from 'react';
import { FieldConfig } from '@/types/forms';
import { Loader2 } from 'lucide-react';
import { __ } from '@wordpress/i18n';
import ReactMarkdown from 'react-markdown';
import remarkGfm from 'remark-gfm';
import rehypeRaw from 'rehype-raw';
import rehypeSanitize from 'rehype-sanitize';

interface MarkdownFieldRendererProps {
  fieldKey: string;
  config: FieldConfig;
  moduleSlug?: string;
}

export function MarkdownFieldRenderer({ fieldKey, config, moduleSlug }: MarkdownFieldRendererProps) {
  const [content, setContent] = useState<string>('');
  const [loading, setLoading] = useState<boolean>(true);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    const loadMarkdown = async () => {
      if (!config.markdown_file) {
        setError(__('No markdown file specified', 'supercharger'));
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
        // Construct the path to the markdown file
        const modulePath = window.superchargerAdmin.pluginUrl + `modules/${currentModuleSlug}/${config.markdown_file}`;

        const response = await fetch(modulePath);

        if (!response.ok) {
          throw new Error(`Failed to load markdown file: ${response.statusText}`);
        }

        const markdown = await response.text();
        setContent(markdown);
      } catch (err) {
        console.error('Error loading markdown file:', err);
        console.error('Debug info:', {
          fieldKey,
          markdownFile: config.markdown_file,
          moduleSlug: currentModuleSlug,
        });
        setError(err instanceof Error ? err.message : __('Unknown error occurred', 'supercharger'));
      } finally {
        setLoading(false);
      }
    };

    loadMarkdown();
  }, [fieldKey, config.markdown_file, moduleSlug]);

  if (loading) {
    return (
      <div className="p-8 bg-gray-50 border rounded-lg flex items-center justify-center">
        <div className="flex items-center gap-3 text-gray-600">
          <Loader2 className="h-5 w-5 animate-spin" />
          <span>{__('Loading documentation...', 'supercharger')}</span>
        </div>
      </div>
    );
  }

  if (error) {
    return (
      <div className="p-6 bg-red-50 border border-red-200 rounded-lg">
        <div className="text-sm text-red-600">
          <strong>{__('Error loading documentation:', 'supercharger')}</strong> {error}
        </div>
        <div className="text-xs text-red-500 mt-2">
          Field: {fieldKey}, File: {config.markdown_file || 'undefined'}
        </div>
      </div>
    );
  }

  return (
    <div className="markdown-content prose prose-sm max-w-none">
      <ReactMarkdown
        remarkPlugins={[remarkGfm]}
        rehypePlugins={[rehypeRaw, rehypeSanitize]}
        components={{
          h1: ({ children }) => <h1 className="text-2xl font-bold mt-5 mb-3 text-gray-900">{children}</h1>,
          h2: ({ children }) => <h2 className="text-base font-semibold mt-5 mb-2 text-gray-900">{children}</h2>,
          h3: ({ children }) => <h3 className="text-base font-semibold mt-4 mb-2 text-gray-900">{children}</h3>,
          h4: ({ children }) => <h4 className="text-base font-semibold mt-4 mb-2 text-gray-900">{children}</h4>,
          p: ({ children }) => <p className="text-sm mb-2 text-gray-800 leading-relaxed">{children}</p>,
          a: ({ href, children }) => (
            <a
              href={href}
              className="text-brand-600 hover:text-brand-800 underline"
              target="_blank"
              rel="noopener noreferrer"
            >
              {children}
            </a>
          ),
          code: ({ className, children }: { className?: string; children?: React.ReactNode }) => {
            const isInline = !className || !className.startsWith('language-');
            return isInline ? (
              <code className="px-1.5 py-0.5 bg-gray-100 text-red-600 rounded text-sm font-mono">{children}</code>
            ) : (
              <code className={className + ' text-sm font-mono text-gray-900 bg-transparent block whitespace-pre'}>
                {children}
              </code>
            );
          },
          pre: ({ children }) => (
            <pre className="bg-gray-100 text-gray-900 p-4 rounded-lg overflow-x-auto my-4 border border-gray-200 [&>code]:block [&>code]:whitespace-pre">
              {children}
            </pre>
          ),
          ul: ({ children }) => <ul className="text-sm list-disc ml-6 my-3 space-y-1">{children}</ul>,
          ol: ({ children }) => <ol className="text-sm list-decimal ml-6 my-3 space-y-1">{children}</ol>,
          li: ({ children }) => <li className="ml-4 mb-2">{children}</li>,
          blockquote: ({ children }) => (
            <blockquote className="text-sm border-l-4 border-gray-300 pl-4 italic text-gray-600 my-4">
              {children}
            </blockquote>
          ),
          hr: () => <hr className="my-8 border-gray-300" />,
          table: ({ children }) => (
            <div className="text-sm overflow-x-auto my-2">
              <table className="min-w-full divide-y divide-gray-200 border">{children}</table>
            </div>
          ),
          thead: ({ children }) => <thead className="bg-gray-50">{children}</thead>,
          tbody: ({ children }) => <tbody className="bg-white divide-y divide-gray-200">{children}</tbody>,
          tr: ({ children }) => <tr>{children}</tr>,
          th: ({ children }) => (
            <th className="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider border">
              {children}
            </th>
          ),
          td: ({ children }) => <td className="px-4 py-2 text-sm text-gray-900 border">{children}</td>,
        }}
      >
        {content}
      </ReactMarkdown>
    </div>
  );
}
