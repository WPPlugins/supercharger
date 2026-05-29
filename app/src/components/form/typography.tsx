// Typography Component for selecting Google Fonts and web-safe fonts with typography controls
import { useState, useEffect, useMemo, useRef, type CSSProperties } from 'react';
import { Dialog, DialogContent, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { Search, X, ChevronDown, Check } from 'lucide-react';
import { __, sprintf } from '@wordpress/i18n';
import { WP_Data } from '@/lib/wp-data';
import { cn } from '@/lib/utils';
import { FieldAttributes, TypographyChoices, TypographyValue } from '@/types/forms';

type TypographyProps_Value = TypographyValue | string | null | undefined;

interface TypographyProps {
  value: TypographyProps_Value;
  onChange: (value: TypographyValue | Record<string, never>) => void;
  placeholder?: string;
  id?: string;
  choices?: TypographyChoices | Record<string, any>;
  attributes?: FieldAttributes;
}

interface Font {
  family: string;
  category: string;
  variants: string[];
  subsets?: string[];
}

// Web-safe fonts that are available on most systems
const WEB_SAFE_FONTS = [
  { family: 'System Font', value: 'inherit', category: 'system' },
  { family: 'Arial', value: 'Arial, sans-serif', category: 'sans-serif' },
  { family: 'Helvetica', value: 'Helvetica, Arial, sans-serif', category: 'sans-serif' },
  { family: 'Georgia', value: 'Georgia, serif', category: 'serif' },
  { family: 'Times New Roman', value: '"Times New Roman", Times, serif', category: 'serif' },
  { family: 'Courier New', value: '"Courier New", Courier, monospace', category: 'monospace' },
  { family: 'Verdana', value: 'Verdana, Geneva, sans-serif', category: 'sans-serif' },
  { family: 'Trebuchet MS', value: '"Trebuchet MS", Helvetica, sans-serif', category: 'sans-serif' },
  { family: 'Palatino', value: '"Palatino Linotype", "Book Antiqua", Palatino, serif', category: 'serif' },
];

const DEFAULT_VARIANTS = ['regular', 'italic', '500', '500italic', '600', '600italic', '700', '700italic'];

const TEXT_TRANSFORMS = ['none', 'capitalize', 'uppercase', 'lowercase', 'initial', 'inherit'];

const cleanValue = (val: TypographyValue): TypographyValue => {
  const next: TypographyValue = {};
  (Object.keys(val) as Array<keyof TypographyValue>).forEach(key => {
    const value = val[key];
    if (value === undefined || value === null || value === '') {
      return;
    }
    next[key] = value as any;
  });
  return next;
};

const normalizeTypographyValue = (val: TypographyProps_Value): TypographyValue => {
  if (!val) {
    return {};
  }

  if (typeof val === 'string') {
    return { 'font-family': val };
  }

  return { ...val };
};

const parseVariant = (variant?: string) => {
  if (!variant) {
    return { weight: undefined, style: undefined };
  }

  const isItalic = variant.includes('italic');
  let numericPart = variant.replace('italic', '');
  if (variant === 'regular' || variant === 'italic') {
    numericPart = '400';
  }
  const weight = numericPart ? numericPart : undefined;
  const style = isItalic ? 'italic' : 'normal';

  return { weight, style };
};

const formatVariantLabel = (variant: string) => {
  if (variant === 'regular') {
    return __('Regular 400', 'supercharger');
  }
  if (variant === 'italic') {
    return __('Regular 400 Italic', 'supercharger');
  }

  const isItalic = variant.includes('italic');
  const numeric = variant.replace('italic', '') || '400';
  const style = isItalic ? ' Italic' : '';
  return `${numeric}${style}`;
};

const isTypographyChoices = (choices?: TypographyChoices | Record<string, any>): choices is TypographyChoices => {
  if (!choices || typeof choices !== 'object') {
    return false;
  }
  if ('variant' in choices || 'weights' in choices || 'textTransform' in choices) {
    return true;
  }
  return false;
};

export function Typography({ value, onChange, placeholder, id, choices, attributes }: TypographyProps) {
  placeholder = placeholder ?? __('Select font', 'supercharger');
  const typographyValue = normalizeTypographyValue(value);
  const [googleFonts, setGoogleFonts] = useState<Font[]>([]);
  const [searchTerm, setSearchTerm] = useState('');
  const [loading, setLoading] = useState(false);
  const [displayCount, setDisplayCount] = useState(50);
  const [open, setOpen] = useState(false);
  const scrollRef = useRef<HTMLDivElement>(null);

  const typographyChoices = isTypographyChoices(choices) ? choices : undefined;
  const supportsGlobal = Boolean(attributes?.allow_global);
  const defaultGlobal = attributes?.global_default ?? false;
  const isUsingGlobal = supportsGlobal
    ? typeof typographyValue.use_global === 'boolean'
      ? typographyValue.use_global
      : defaultGlobal
    : false;
  const globalLabel = attributes?.global_label || __('Use global typography', 'supercharger');
  const globalDescription = attributes?.global_description;

  // Load Google Fonts list
  useEffect(() => {
    loadGoogleFonts();
  }, []);

  const loadGoogleFonts = async () => {
    const cachedFonts = sessionStorage.getItem('supercharger_google_fonts');
    if (cachedFonts) {
      try {
        const parsed = JSON.parse(cachedFonts);
        setGoogleFonts(parsed);
        return;
      } catch (e) {
        console.warn('Failed to parse cached fonts', e);
      }
    }

    setLoading(true);
    try {
      const apiUrl = WP_Data.apiUrl;
      const googleFontsUrl = `${apiUrl}google-fonts`;

      const response = await fetch(googleFontsUrl, {
        headers: {
          'X-WP-Nonce': WP_Data.nonce,
        },
      });

      if (!response.ok) {
        const errorText = await response.text();
        console.error(`Failed to load fonts: ${response.status} ${response.statusText}`, errorText);
        throw new Error(`HTTP error! status: ${response.status}`);
      }

      const data = await response.json();

      if (data && data.items && Array.isArray(data.items)) {
        setGoogleFonts(data.items);
        sessionStorage.setItem('supercharger_google_fonts', JSON.stringify(data.items));
      } else {
        setGoogleFonts([]);
      }
    } catch (error) {
      console.error('Could not load Google Fonts list:', error);
      setGoogleFonts([]);
    } finally {
      setLoading(false);
    }
  };

  const filteredGoogleFonts = useMemo(() => {
    if (!searchTerm) return googleFonts;
    return googleFonts.filter(font => font.family.toLowerCase().includes(searchTerm.toLowerCase()));
  }, [googleFonts, searchTerm]);

  useEffect(() => {
    setDisplayCount(50);
  }, [searchTerm]);

  const handleScroll = (e: React.UIEvent<HTMLDivElement>) => {
    const target = e.currentTarget;
    const bottom = target.scrollHeight - target.scrollTop <= target.clientHeight + 100;

    if (bottom && displayCount < filteredGoogleFonts.length) {
      setDisplayCount(prev => Math.min(prev + 50, filteredGoogleFonts.length));
    }
  };

  const loadGoogleFont = (fontFamily: string, variants?: string[]) => {
    const normalizedFamily = fontFamily.replace(/ /g, '+');
    const existingLink = document.querySelector(`link[data-font-family="${fontFamily}"]`);
    if (existingLink) return;

    const weights = variants?.length
      ? variants.map(v => v.replace('italic', '') || '400').filter(w => /^\d+$/.test(w))
      : ['400'];
    const uniqueWeights = Array.from(new Set(weights.length ? weights : ['400']));
    const weightParam = uniqueWeights.join(';');

    const link = document.createElement('link');
    link.href = `https://fonts.googleapis.com/css2?family=${normalizedFamily}:wght@${weightParam}&display=swap`;
    link.rel = 'stylesheet';
    link.setAttribute('data-font-family', fontFamily);
    link.crossOrigin = 'anonymous';
    document.head.appendChild(link);
  };

  const selectedFontFamily = typographyValue['font-family'] || '';

  const selectedGoogleFont = useMemo(() => {
    if (!selectedFontFamily) return undefined;
    return googleFonts.find(
      font => font.family === selectedFontFamily || `"${font.family}", ${font.category}` === selectedFontFamily
    );
  }, [googleFonts, selectedFontFamily]);

  const variantOptions = useMemo(() => {
    if (typographyChoices?.variant?.length) {
      return typographyChoices.variant;
    }
    if (selectedGoogleFont?.variants?.length) {
      return selectedGoogleFont.variants;
    }
    return DEFAULT_VARIANTS;
  }, [selectedGoogleFont, typographyChoices]);

  const textTransformOptions = useMemo(() => {
    if (typographyChoices?.textTransform?.length) {
      return typographyChoices.textTransform;
    }
    return TEXT_TRANSFORMS;
  }, [typographyChoices]);

  // Load the currently selected Google Font for preview when dialog opens
  useEffect(() => {
    if (open && selectedGoogleFont) {
      loadGoogleFont(selectedGoogleFont.family, selectedGoogleFont.variants);
    }
  }, [open, selectedGoogleFont]);

  const setTypographyValue = (patch: Partial<TypographyValue>, replace = false) => {
    const base = replace ? {} : { ...typographyValue };

    if (replace && typeof typographyValue.use_global !== 'undefined' && typeof patch.use_global === 'undefined') {
      (base as TypographyValue).use_global = typographyValue.use_global;
    }

    const next = cleanValue({ ...base, ...patch });
    onChange(Object.keys(next).length ? next : {});
  };

  const handleFontSelect = (font: { label: string; value: string; isWebSafe?: boolean; data?: Font }) => {
    const next: TypographyValue = {
      ...typographyValue,
      'font-family': font.value,
    };

    if (font.data?.subsets?.length) {
      next.subsets = font.data.subsets;
    } else {
      delete next.subsets;
    }

    const variantsFromFont = font.data?.variants ?? variantOptions;
    if (variantsFromFont.length) {
      const defaultVariant = variantsFromFont.includes('regular') ? 'regular' : variantsFromFont[0];
      const { weight, style } = parseVariant(defaultVariant);
      next.variant = defaultVariant;
      if (weight) {
        next['font-weight'] = weight;
      }
      if (style) {
        next['font-style'] = style;
      }
    }

    setTypographyValue(next, true);
    // Don't close popover - let user continue customizing

    if (!font.isWebSafe) {
      loadGoogleFont(font.label, font.data?.variants);
    }

    if (supportsGlobal) {
      next.use_global = false;
    }
  };

  const getTypographySummary = () => {
    if (supportsGlobal && isUsingGlobal) {
      return globalLabel;
    }

    if (!selectedFontFamily) return placeholder;

    const parts: string[] = [];

    const webSafeFont = WEB_SAFE_FONTS.find(f => f.value === selectedFontFamily || f.family === selectedFontFamily);
    const fontName = webSafeFont
      ? webSafeFont.family
      : selectedGoogleFont
      ? selectedGoogleFont.family
      : selectedFontFamily;

    parts.push(fontName);

    if (typographyValue['font-weight']) {
      parts.push(String(typographyValue['font-weight']));
    }

    if (typographyValue['font-style'] && typographyValue['font-style'] !== 'normal') {
      parts.push(String(typographyValue['font-style']));
    }

    if (typographyValue['font-size']) {
      parts.push(String(typographyValue['font-size']));
    }

    return parts.join(' · ');
  };

  const previewStyle: CSSProperties = {
    fontFamily: typographyValue['font-family'] || undefined,
    fontWeight: typographyValue['font-weight'] as React.CSSProperties['fontWeight'],
    fontStyle: typographyValue['font-style'] as React.CSSProperties['fontStyle'],
    fontSize: typographyValue['font-size'],
    lineHeight: typographyValue['line-height'],
    letterSpacing: typographyValue['letter-spacing'],
    textTransform: typographyValue['text-transform'] as React.CSSProperties['textTransform'],
  };

  const handleVariantChange = (nextVariant: string) => {
    const { weight, style } = parseVariant(nextVariant);
    setTypographyValue({
      variant: nextVariant,
      'font-weight': weight,
      'font-style': style,
    });
  };

  const handleGlobalToggle = (checked: boolean) => {
    setTypographyValue({ use_global: checked });

    if (checked) {
      setOpen(false);
    }
  };

  return (
    <div className="space-y-2">
      {supportsGlobal && (
        <div className="flex items-center gap-2">
          <Tooltip>
            <TooltipTrigger asChild>
              <div className="flex items-center">
                <Switch checked={isUsingGlobal} onCheckedChange={handleGlobalToggle} aria-label={globalLabel} />
                <span
                  className="text-xs text-muted-foreground font-medium cursor-pointer ml-2"
                  onClick={() => handleGlobalToggle(!isUsingGlobal)}
                >
                  {globalLabel}
                </span>
              </div>
            </TooltipTrigger>
            {globalDescription && (
              <TooltipContent>
                <p>{globalDescription}</p>
              </TooltipContent>
            )}
          </Tooltip>
        </div>
      )}

      {(!supportsGlobal || !isUsingGlobal) && (
        <>
          <div className="flex items-center gap-2">
            <Dialog open={open} onOpenChange={setOpen}>
              <DialogTrigger asChild>
                <Button
                  id={id}
                  variant="outline"
                  role="combobox"
                  aria-expanded={open}
                  className="flex-1 justify-between font-normal pr-9 bg-zinc-50 dark:bg-input/30"
                >
                  <span className="truncate">{getTypographySummary()}</span>
                  <ChevronDown className="ml-2 h-4 w-4 shrink-0 opacity-50" />
                </Button>
              </DialogTrigger>
              <DialogContent
                className="!max-w-[min(800px,calc(100vw-2rem))] !max-h-[85vh] p-0 gap-0 flex flex-col overflow-hidden"
                showCloseButton={false}
              >
                {/* Search Bar - First Row */}
                <div className="p-3 border-b flex-shrink-0">
                  <div className="relative">
                    <Input
                      type="text"
                      placeholder={__('Search fonts...', 'supercharger')}
                      value={searchTerm}
                      onChange={e => setSearchTerm(e.target.value)}
                      className="pr-10 h-9"
                      autoComplete="off"
                    />
                    {searchTerm ? (
                      <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={() => setSearchTerm('')}
                        className="absolute right-1 top-1/2 -translate-y-1/2 h-7 w-7 p-0"
                      >
                        <X className="h-4 w-4" />
                      </Button>
                    ) : (
                      <Search className="absolute right-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground pointer-events-none" />
                    )}
                  </div>
                </div>

                {/* Main Content - Second Row: Fonts List + Settings */}
                <div className="flex flex-col md:flex-row overflow-y-auto md:overflow-y-hidden flex-1">
                  {/* Font List - Left Column */}
                  <div
                    ref={scrollRef}
                    className="w-full md:w-[380px] overflow-y-auto md:border-r flex-shrink-0 max-h-[20vh] md:max-h-[400px]"
                    onScroll={handleScroll}
                  >
                    <div className="p-1">
                      <div className="px-2 py-1.5 text-xs font-semibold text-muted-foreground">
                        {__('System & Web-Safe Fonts', 'supercharger')}
                      </div>
                      {WEB_SAFE_FONTS.map(font => (
                        <button
                          key={font.value}
                          type="button"
                          onClick={() =>
                            handleFontSelect({
                              label: font.family,
                              value: font.value,
                              isWebSafe: true,
                            })
                          }
                          className={cn(
                            'w-full flex items-center justify-between px-2 py-1.5 text-sm rounded-sm hover:bg-accent hover:text-accent-foreground cursor-pointer transition-colors',
                            selectedFontFamily === font.value && 'bg-accent'
                          )}
                        >
                          <span style={{ fontFamily: font.value }}>{font.family}</span>
                          {selectedFontFamily === font.value && <Check className="h-4 w-4" />}
                        </button>
                      ))}

                      {googleFonts.length > 0 && (
                        <div className="border-t mt-1">
                          <div className="px-2 py-1.5 text-xs font-semibold text-muted-foreground">
                            {searchTerm
                              ? /* translators: %d: number of font search results */ sprintf(__('Google Fonts (%d results)', 'supercharger'), filteredGoogleFonts.length)
                              : __('Google Fonts', 'supercharger')}
                          </div>
                          {loading ? (
                            <div className="px-2 py-8 text-sm text-muted-foreground text-center">{__('Loading fonts...', 'supercharger')}</div>
                          ) : filteredGoogleFonts.length === 0 ? (
                            <div className="px-2 py-8 text-sm text-muted-foreground text-center">{__('No fonts found', 'supercharger')}</div>
                          ) : (
                            <>
                              {filteredGoogleFonts.slice(0, displayCount).map(font => (
                                <button
                                  key={font.family}
                                  type="button"
                                  onClick={() =>
                                    handleFontSelect({
                                      label: font.family,
                                      value: font.family,
                                      data: font,
                                    })
                                  }
                                  className={cn(
                                    'w-full flex items-center justify-between px-2 py-1.5 text-sm rounded-sm hover:bg-accent hover:text-accent-foreground cursor-pointer transition-colors',
                                    selectedFontFamily === font.family && 'bg-accent'
                                  )}
                                >
                                  <span className="flex items-center gap-2">
                                    <span>{font.family}</span>
                                    <span className="text-xs text-muted-foreground">{font.category}</span>
                                  </span>
                                  {selectedFontFamily === font.family && <Check className="h-4 w-4" />}
                                </button>
                              ))}
                              {displayCount < filteredGoogleFonts.length && (
                                <div className="px-2 py-2 text-xs text-muted-foreground text-center">
                                  {/* translators: %1$d: number of fonts currently displayed, %2$d: total number of matching fonts */ sprintf(__('Showing %1$d of %2$d - scroll for more', 'supercharger'), displayCount, filteredGoogleFonts.length)}
                                </div>
                              )}
                            </>
                          )}
                        </div>
                      )}
                    </div>
                  </div>

                  {/* Settings - Right Column */}
                  <div className="flex-1 p-3 border-t md:border-t-0 overflow-y-visible">
                    <div className="space-y-3">
                      <div className="space-y-1">
                        <Label htmlFor={`${id}-variant`}>{__('Variant', 'supercharger')}</Label>
                        <Select
                          value={typographyValue.variant || ''}
                          onValueChange={handleVariantChange}
                          disabled={!selectedFontFamily}
                        >
                          <SelectTrigger id={`${id}-variant`}>
                            <SelectValue placeholder={__('Select variant', 'supercharger')} />
                          </SelectTrigger>
                          <SelectContent>
                            {variantOptions.map(option => (
                              <SelectItem value={option} key={option}>
                                {formatVariantLabel(option)}
                              </SelectItem>
                            ))}
                          </SelectContent>
                        </Select>
                      </div>

                      <div className="grid grid-cols-2 gap-3">
                        <div className="space-y-1">
                          <Label htmlFor={`${id}-weight`}>{__('Font weight', 'supercharger')}</Label>
                          <Input
                            id={`${id}-weight`}
                            value={typographyValue['font-weight'] ?? ''}
                            placeholder="400"
                            onChange={e => setTypographyValue({ 'font-weight': e.target.value })}
                          />
                        </div>
                        <div className="space-y-1">
                          <Label htmlFor={`${id}-style`}>{__('Font style', 'supercharger')}</Label>
                          <Select
                            value={typographyValue['font-style'] || 'normal'}
                            onValueChange={val => setTypographyValue({ 'font-style': val })}
                          >
                            <SelectTrigger id={`${id}-style`}>
                              <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                              <SelectItem value="normal">{__('Normal', 'supercharger')}</SelectItem>
                              <SelectItem value="italic">{__('Italic', 'supercharger')}</SelectItem>
                              <SelectItem value="oblique">{__('Oblique', 'supercharger')}</SelectItem>
                            </SelectContent>
                          </Select>
                        </div>
                      </div>

                      <div className="grid grid-cols-2 gap-3">
                        <div className="space-y-1">
                          <Label htmlFor={`${id}-size`}>{__('Font size', 'supercharger')}</Label>
                          <Input
                            id={`${id}-size`}
                            value={typographyValue['font-size'] ?? ''}
                            placeholder={attributes?.placeholder || '1em'}
                            onChange={e => setTypographyValue({ 'font-size': e.target.value })}
                          />
                        </div>
                        <div className="space-y-1">
                          <Label htmlFor={`${id}-line-height`}>{__('Line height', 'supercharger')}</Label>
                          <Input
                            id={`${id}-line-height`}
                            value={typographyValue['line-height'] ?? ''}
                            placeholder="1.5"
                            onChange={e => setTypographyValue({ 'line-height': e.target.value })}
                          />
                        </div>
                      </div>

                      <div className="grid grid-cols-2 gap-3">
                        <div className="space-y-1">
                          <Label htmlFor={`${id}-letter-spacing`}>{__('Letter spacing', 'supercharger')}</Label>
                          <Input
                            id={`${id}-letter-spacing`}
                            value={typographyValue['letter-spacing'] ?? ''}
                            placeholder="-0.01em"
                            onChange={e => setTypographyValue({ 'letter-spacing': e.target.value })}
                          />
                        </div>
                        <div className="space-y-1">
                          <Label htmlFor={`${id}-text-transform`}>{__('Text transform', 'supercharger')}</Label>
                          <Select
                            value={typographyValue['text-transform'] || 'none'}
                            onValueChange={val => setTypographyValue({ 'text-transform': val })}
                          >
                            <SelectTrigger id={`${id}-text-transform`}>
                              <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                              {textTransformOptions.map(option => (
                                <SelectItem value={option} key={option}>
                                  {option === '' ? __('Default', 'supercharger') : option.charAt(0).toUpperCase() + option.slice(1)}
                                </SelectItem>
                              ))}
                            </SelectContent>
                          </Select>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>

                {/* Preview - Third Row */}
                {selectedFontFamily && (
                  <div className="p-3 border-t border-b flex-shrink-0">
                    <Label className="text-xs text-muted-foreground mb-1.5 block">{__('Preview', 'supercharger')}</Label>
                    <div className="p-3 border rounded-md bg-muted/40 text-lg leading-relaxed" style={previewStyle}>
                      {__('The quick brown fox jumps over the lazy dog', 'supercharger')}
                    </div>
                  </div>
                )}

                {/* Buttons - Fourth Row */}
                <div className="p-3 flex gap-2 flex-shrink-0">
                  <Button type="button" variant="outline" size="sm" onClick={() => setOpen(false)} className="flex-1">
                    {__('Close', 'supercharger')}
                  </Button>
                  {selectedFontFamily && (
                    <Button type="button" variant="default" size="sm" onClick={() => setOpen(false)} className="flex-1">
                      {__('Apply', 'supercharger')}
                    </Button>
                  )}
                </div>
              </DialogContent>
            </Dialog>

            {selectedFontFamily && (
              <button
                type="button"
                onClick={() => setTypographyValue({ use_global: typographyValue.use_global }, true)}
                className="p-2 rounded-md border bg-white dark:bg-slate-800 text-muted-foreground hover:text-foreground hover:bg-accent border-slate-200 dark:border-slate-700 transition-colors"
                aria-label={__('Clear typography', 'supercharger')}
              >
                <X className="h-4 w-4" />
              </button>
            )}
          </div>
        </>
      )}
    </div>
  );
}
