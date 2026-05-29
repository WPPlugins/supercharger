// Newsletter subscription card for PRO license holders
import { useState } from 'react';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { EnvelopeIcon, CheckCircleIcon } from '@heroicons/react/24/outline';
import { WP_Data } from '@/lib/wp-data';
import { useSubscribeNewsletterMutation } from '@/store/api/license';
import { __ } from '@wordpress/i18n';

interface NewsletterCardProps {
  isProActive: boolean;
}

export function NewsletterCard({ isProActive }: NewsletterCardProps) {
  // Check if already subscribed on page load
  const wasSubscribedOnLoad = WP_Data.newsletter?.subscribed || false;

  // Pre-fill with current user's email from WP
  const [email, setEmail] = useState(() => WP_Data.currentUser?.email || '');
  const [justSubscribed, setJustSubscribed] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [agreeTerms, setAgreeTerms] = useState(false);

  const [subscribe, { isLoading: isSubmitting }] = useSubscribeNewsletterMutation();

  // Don't show for non-PRO users or if already subscribed before page load
  if (!isProActive || wasSubscribedOnLoad) {
    return null;
  }

  const handleSubscribe = async (e: React.FormEvent) => {
    e.preventDefault();
    setError(null);

    if (!email) {
      setError(__('Please enter your email address.', 'supercharger'));
      return;
    }

    if (!agreeTerms) {
      setError(__('Please agree to the terms.', 'supercharger'));
      return;
    }

    try {
      const result = await subscribe({ email }).unwrap();

      if (result.subscribed) {
        // Update WP_Data so the form stays hidden on tab navigation
        if (WP_Data.newsletter) {
          WP_Data.newsletter.subscribed = true;
        }
        setJustSubscribed(true);
      } else {
        setError(result.message || __('Subscription failed. Please try again.', 'supercharger'));
      }
    } catch (err: unknown) {
      const errorMessage =
        err && typeof err === 'object' && 'data' in err
          ? (err as { data?: { message?: string } }).data?.message
          : null;
      setError(errorMessage || __('Network error. Please try again later.', 'supercharger'));
    }
  };

  if (justSubscribed) {
    return (
      <Card className="p-6 border border-green-100 bg-green-50">
        <div className="flex items-center gap-3">
          <CheckCircleIcon className="w-6 h-6 text-green-600" />
          <div>
            <h3 className="font-medium text-green-800">{__('Subscribed!', 'supercharger')}</h3>
            <p className="text-sm text-green-700">{__('Thank you for subscribing to our newsletter.', 'supercharger')}</p>
          </div>
        </div>
      </Card>
    );
  }

  return (
    <Card className="p-6 border border-gray-100">
      <div className="flex items-center gap-3 mb-4">
        <div className="p-2 rounded-lg bg-gray-100">
          <EnvelopeIcon className="w-5 h-5 text-gray-600" />
        </div>
        <div>
          <h2 className="text-lg font-semibold">{__('Stay Updated', 'supercharger')}</h2>
          <p className="text-sm text-gray-500">{__('Get notified about new features and updates', 'supercharger')}</p>
        </div>
      </div>

      {error && <div className="mb-4 p-3 bg-red-50 border border-red-200 rounded-lg text-red-700 text-sm">{error}</div>}

      <form onSubmit={handleSubscribe} className="space-y-4">
        <div>
          <Label htmlFor="newsletter-email">{__('Email Address', 'supercharger')}</Label>
          <Input
            id="newsletter-email"
            type="email"
            placeholder="your@email.com"
            value={email}
            onChange={e => setEmail(e.target.value)}
            className="mt-1"
          />
        </div>

        <div className="flex items-center gap-2">
          <input
            type="checkbox"
            id="agree-terms"
            checked={agreeTerms}
            onChange={e => setAgreeTerms(e.target.checked)}
            className="!mt-0"
          />
          <label htmlFor="agree-terms" className="text-sm text-gray-600 cursor-pointer">
            {__('I agree to the', 'supercharger')}{' '}
            <a href={WP_Data.urls.terms} target="_blank" rel="noopener noreferrer" className="text-primary underline">
              {__('Terms', 'supercharger')}
            </a>{' '}
            {__('and', 'supercharger')}{' '}
            <a href={WP_Data.urls.privacy} target="_blank" rel="noopener noreferrer" className="text-primary underline">
              {__('Privacy Policy', 'supercharger')}
            </a>
          </label>
        </div>

        <Button type="submit" disabled={isSubmitting || !email || !agreeTerms} className="w-full">
          {isSubmitting ? __('Subscribing...', 'supercharger') : __('Subscribe to Newsletter', 'supercharger')}
        </Button>
      </form>
    </Card>
  );
}
