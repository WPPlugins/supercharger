import * as React from 'react';
import { RgbaColorPicker, RgbaColor } from 'react-colorful';
import { Popover, PopoverContent, PopoverTrigger } from './popover';
import { Input } from './input';
import { cn } from '@/lib/utils';

// Parse color string to RgbaColor object
function parseColor(color: string): RgbaColor {
  if (!color) {
    return { r: 0, g: 0, b: 0, a: 1 };
  }

  const trimmed = color.trim().toLowerCase();

  // Handle rgba(r, g, b, a)
  const rgbaMatch = trimmed.match(/^rgba?\s*\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*(?:,\s*([\d.]+))?\s*\)$/);
  if (rgbaMatch) {
    return {
      r: Math.min(255, Math.max(0, parseInt(rgbaMatch[1], 10))),
      g: Math.min(255, Math.max(0, parseInt(rgbaMatch[2], 10))),
      b: Math.min(255, Math.max(0, parseInt(rgbaMatch[3], 10))),
      a: rgbaMatch[4] !== undefined ? Math.min(1, Math.max(0, parseFloat(rgbaMatch[4]))) : 1,
    };
  }

  // Handle hex colors (#rgb, #rrggbb, #rrggbbaa)
  const hexMatch = trimmed.match(/^#([0-9a-f]{3,8})$/);
  if (hexMatch) {
    const hex = hexMatch[1];
    if (hex.length === 3) {
      return {
        r: parseInt(hex[0] + hex[0], 16),
        g: parseInt(hex[1] + hex[1], 16),
        b: parseInt(hex[2] + hex[2], 16),
        a: 1,
      };
    }
    if (hex.length === 4) {
      return {
        r: parseInt(hex[0] + hex[0], 16),
        g: parseInt(hex[1] + hex[1], 16),
        b: parseInt(hex[2] + hex[2], 16),
        a: parseInt(hex[3] + hex[3], 16) / 255,
      };
    }
    if (hex.length === 6) {
      return {
        r: parseInt(hex.slice(0, 2), 16),
        g: parseInt(hex.slice(2, 4), 16),
        b: parseInt(hex.slice(4, 6), 16),
        a: 1,
      };
    }
    if (hex.length === 8) {
      return {
        r: parseInt(hex.slice(0, 2), 16),
        g: parseInt(hex.slice(2, 4), 16),
        b: parseInt(hex.slice(4, 6), 16),
        a: parseInt(hex.slice(6, 8), 16) / 255,
      };
    }
  }

  return { r: 0, g: 0, b: 0, a: 1 };
}

// Convert RgbaColor to string
function rgbaToString(color: RgbaColor): string {
  if (color.a === 1) {
    const toHex = (n: number) => n.toString(16).padStart(2, '0');
    return `#${toHex(color.r)}${toHex(color.g)}${toHex(color.b)}`;
  }
  return `rgba(${color.r}, ${color.g}, ${color.b}, ${color.a})`;
}

// Convert RgbaColor to CSS background (with checkerboard for transparency)
function getColorPreviewStyle(color: RgbaColor): React.CSSProperties {
  const colorStr = `rgba(${color.r}, ${color.g}, ${color.b}, ${color.a})`;
  if (color.a < 1) {
    return {
      backgroundImage: `linear-gradient(${colorStr}, ${colorStr}),
        linear-gradient(45deg, #ccc 25%, transparent 25%),
        linear-gradient(-45deg, #ccc 25%, transparent 25%),
        linear-gradient(45deg, transparent 75%, #ccc 75%),
        linear-gradient(-45deg, transparent 75%, #ccc 75%)`,
      backgroundSize: '100% 100%, 8px 8px, 8px 8px, 8px 8px, 8px 8px',
      backgroundPosition: '0 0, 0 0, 4px 0, 4px -4px, 0 4px',
    };
  }
  return { backgroundColor: colorStr };
}

interface ColorPickerProps {
  value: string;
  onChange: (value: string) => void;
  disabled?: boolean;
  className?: string;
  placeholder?: string;
}

export function ColorPicker({
  value,
  onChange,
  disabled = false,
  className,
  placeholder = '#000000',
}: ColorPickerProps) {
  const [open, setOpen] = React.useState(false);
  const [inputValue, setInputValue] = React.useState(value || '');
  const parsedColor = React.useMemo(() => parseColor(value), [value]);

  // Sync input value when external value changes
  React.useEffect(() => {
    setInputValue(value || '');
  }, [value]);

  const handlePickerChange = (color: RgbaColor) => {
    const colorString = rgbaToString(color);
    setInputValue(colorString);
    onChange(colorString);
  };

  const handleInputChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const newValue = e.target.value;
    setInputValue(newValue);
  };

  const handleInputBlur = () => {
    // Validate and format the color on blur
    if (inputValue.trim()) {
      const parsed = parseColor(inputValue);
      const formatted = rgbaToString(parsed);
      setInputValue(formatted);
      onChange(formatted);
    } else {
      onChange('');
    }
  };

  const handleKeyDown = (e: React.KeyboardEvent<HTMLInputElement>) => {
    if (e.key === 'Enter') {
      e.currentTarget.blur();
    }
  };

  return (
    <div className={cn('flex items-center gap-2', className)}>
      <Popover open={open} onOpenChange={setOpen}>
        <PopoverTrigger asChild disabled={disabled}>
          <button
            type="button"
            className={cn(
              'w-9 h-9 rounded-md border border-input shrink-0 cursor-pointer transition-colors',
              'hover:border-primary focus:outline-none focus:ring-2 focus:ring-ring focus:ring-offset-2',
              disabled && 'opacity-50 cursor-not-allowed'
            )}
            style={value ? getColorPreviewStyle(parsedColor) : { backgroundColor: '#fff' }}
            aria-label="Pick color"
          />
        </PopoverTrigger>
        <PopoverContent className="w-auto p-3" align="start">
          <RgbaColorPicker
            color={parsedColor}
            onChange={handlePickerChange}
          />
          <div className="mt-3 text-xs text-muted-foreground">
            Supports: #hex, rgb(), rgba()
          </div>
        </PopoverContent>
      </Popover>
      <Input
        type="text"
        value={inputValue}
        onChange={handleInputChange}
        onBlur={handleInputBlur}
        onKeyDown={handleKeyDown}
        placeholder={placeholder}
        disabled={disabled}
        className="flex-1 font-mono text-sm"
      />
    </div>
  );
}

export { parseColor, rgbaToString };
