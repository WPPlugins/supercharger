// Import/Export settings tab
import { useState, useRef } from 'react';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { Card } from '@/components/ui/card';
import { useToast } from '@/components/ui/use-toast';
import { useLazyExportSettingsQuery, useImportSettingsMutation } from '@/store/api/settings';
import { Download, Upload, FileText, AlertCircle, CheckCircle } from 'lucide-react';
import { __, sprintf } from '@wordpress/i18n';

export function ImportExportTab() {
  const [exportData, setExportData] = useState('');
  const [importData, setImportData] = useState('');
  const [isExporting, setIsExporting] = useState(false);
  const fileInputRef = useRef<HTMLInputElement>(null);
  const { toast } = useToast();

  const [triggerExport] = useLazyExportSettingsQuery();
  const [importSettings, { isLoading: isImporting }] = useImportSettingsMutation();

  const handleExport = async () => {
    setIsExporting(true);
    setExportData('');
    try {
      const result = await triggerExport();
      if (result.data) {
        const exportString = JSON.stringify(result.data, null, 2);
        setExportData(exportString);
        toast({
          title: __('Settings exported successfully', 'supercharger'),
          description: __('Your settings have been exported. You can now copy the JSON or download the file.', 'supercharger'),
          variant: 'success',
        });
      }
    } catch (error) {
      toast({
        title: __('Export failed', 'supercharger'),
        description: __('Failed to export settings. Please try again.', 'supercharger'),
        variant: 'destructive',
      });
    } finally {
      setIsExporting(false);
    }
  };

  const handleDownloadExport = () => {
    if (!exportData) return;

    const blob = new Blob([exportData], { type: 'application/json' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `supercharger-settings-${new Date().toISOString().slice(0, 19).replace(/:/g, '-')}.json`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
  };

  const handleImport = async () => {
    if (!importData.trim()) return;

    try {
      const settingsData = JSON.parse(importData);
      const result = await importSettings({ settings: settingsData });

      if (result.data) {
        const { imported_count, failed_count, errors } = result.data;

        if (failed_count === 0) {
          toast({
            title: __('Settings imported successfully', 'supercharger'),
            /* translators: %d: number of settings successfully imported */
            description: sprintf(__('Successfully imported %d settings.', 'supercharger'), imported_count),
            variant: 'success',
          });
        } else {
          toast({
            title: __('Settings partially imported', 'supercharger'),
            /* translators: %1$d: number of settings imported, %2$d: number of import failures */
            description: sprintf(__('Imported %1$d settings with %2$d failures. Check console for details.', 'supercharger'), imported_count, failed_count),
            variant: 'destructive',
          });
          console.error('Import errors:', errors);
        }
        handleClearImportData();
      }
    } catch (error) {
      toast({
        title: __('Import failed', 'supercharger'),
        description:
          error instanceof Error && error.message.includes('JSON')
            ? __('Invalid JSON format. Please check your data.', 'supercharger')
            : __('Failed to import settings. Please try again.', 'supercharger'),
        variant: 'destructive',
      });
    }
  };

  const handleFileUpload = (event: React.ChangeEvent<HTMLInputElement>) => {
    const file = event.target.files?.[0];
    if (!file) return;

    if (file.type !== 'application/json' && !file.name.endsWith('.json')) {
      toast({
        title: __('Invalid file type', 'supercharger'),
        description: __('Please select a JSON file.', 'supercharger'),
        variant: 'destructive',
      });
      return;
    }

    const reader = new FileReader();
    reader.onload = e => {
      const content = e.target?.result as string;
      setImportData(content);
    };
    reader.readAsText(file);
  };

  const handleClearImportData = () => {
    setImportData('');
    if (fileInputRef.current) {
      fileInputRef.current.value = '';
    }
  };

  return (
    <div className="space-y-6">
      <div>
        <h3 className="text-lg font-medium">{__('Import/Export Settings', 'supercharger')}</h3>
        <p className="text-sm text-gray-500 mt-1">{__('Backup and restore your Supercharger configuration.', 'supercharger')}</p>
      </div>

      {/* Export Section */}
      <Card className="p-4">
        <div className="flex items-center gap-2 mb-3">
          <Download className="h-5 w-5" />
          <h4 className="text-base font-medium">{__('Export Settings', 'supercharger')}</h4>
        </div>
        <p className="text-sm text-gray-600 mb-4">
          {__('Export your current settings configuration as JSON. This includes plugin settings and all module configurations.', 'supercharger')}
        </p>

        <div className="flex gap-2">
          <Button onClick={handleExport} disabled={isExporting} className="bg-brand hover:bg-brand/90">
            {isExporting ? __('Exporting...', 'supercharger') : __('Export Settings', 'supercharger')}
          </Button>
        </div>

        {isExporting && (
          <div className="mt-4 py-4">
            <div className="inline-flex gap-2 text-sm text-brand-600">
              <div className="animate-spin h-4 w-4 border-2 border-brand-600 border-t-transparent rounded-full"></div>
              {__('Exporting settings...', 'supercharger')}
            </div>
          </div>
        )}

        {!isExporting && exportData && (
          <div className="mt-4 space-y-3">
            <div className="flex items-center gap-2 text-sm text-green-600">
              <CheckCircle className="h-4 w-4" />
              {__('Settings exported successfully', 'supercharger')}
            </div>
            <div className="flex gap-2">
              <Button onClick={handleDownloadExport} size="sm" variant="outline">
                <Download className="h-4 w-4 mr-1" />
                {__('Download JSON', 'supercharger')}
              </Button>
              <Button onClick={() => navigator.clipboard.writeText(exportData)} size="sm" variant="outline">
                {__('Copy to Clipboard', 'supercharger')}
              </Button>
            </div>
            <Textarea
              value={exportData}
              readOnly
              rows={8}
              className="font-mono text-xs"
              placeholder={__('Exported settings will appear here...', 'supercharger')}
            />
          </div>
        )}
      </Card>

      {/* Import Section */}
      <Card className="p-4">
        <div className="flex items-center gap-2 mb-3">
          <Upload className="h-5 w-5" />
          <h4 className="text-base font-medium">{__('Import Settings', 'supercharger')}</h4>
        </div>
        <p className="text-sm text-gray-600 mb-4">
          {__('Import settings from a JSON configuration. This will merge with your current settings.', 'supercharger')}
        </p>
        <div className="space-y-4">
          {/* File Upload */}
          <div className="flex gap-2">
            <input
              ref={fileInputRef}
              type="file"
              accept=".json,application/json"
              onChange={handleFileUpload}
              className="hidden"
            />
            <Button
              onClick={() => fileInputRef.current?.click()}
              variant="outline"
              size="sm"
              className="flex items-center gap-2"
            >
              <FileText className="h-4 w-4" />
              {__('Choose JSON File', 'supercharger')}
            </Button>
          </div>

          {/* Manual Input */}
          <Textarea
            value={importData}
            onChange={e => setImportData(e.target.value)}
            rows={8}
            className="font-mono text-xs"
            placeholder={__('Paste your settings JSON here or use the file chooser above...', 'supercharger')}
          />

          <div className="flex gap-2">
            <Button
              onClick={handleImport}
              disabled={!importData.trim() || isImporting}
              className="bg-brand hover:bg-brand/90"
            >
              {isImporting ? __('Importing...', 'supercharger') : __('Import Settings', 'supercharger')}
            </Button>
            <Button variant="outline" onClick={handleClearImportData} disabled={!importData.trim()}>
              {__('Clear', 'supercharger')}
            </Button>
          </div>
        </div>
      </Card>

      <div className="bg-amber-50 border border-amber-200 rounded-lg p-4">
        <div className="flex items-start gap-2 mb-2">
          <AlertCircle className="h-4 w-4 text-amber-600 mt-0.5 flex-shrink-0" />
          <h4 className="text-sm font-medium text-amber-900">{__('Important Notes', 'supercharger')}</h4>
        </div>
        <ul className="text-sm text-amber-700 space-y-1 ml-6">
          <li>• {__('Always backup your current settings before importing', 'supercharger')}</li>
          <li>• {__('Export includes both plugin settings and all module configurations', 'supercharger')}</li>
          <li>• {__('Import will merge settings, not completely replace them', 'supercharger')}</li>
        </ul>
      </div>
    </div>
  );
}
