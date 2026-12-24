import { Form } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

export type RegistrationMode = 'open' | 'invite' | 'closed';

export type PreferencesFormProps = {
    timezone: string;
    timezones: string[];
    guestBrowsing: boolean;
    registrationMode: RegistrationMode;
    registrationModes: RegistrationMode[];
    hasTmdbApiKey: boolean;
    form: { action: string; method: 'get' | 'post' }; // a Wayfinder .form() result
    submitLabel: string;
    allowClearTmdbKey?: boolean; // admin settings page passes true
};

const registrationModeOptions: Record<
    RegistrationMode,
    { label: string; description: string }
> = {
    open: { label: 'Open', description: 'Anyone can create an account.' },
    invite: {
        label: 'Invite only',
        description: 'People need an invite link.',
    },
    closed: { label: 'Closed', description: 'Only admins add accounts.' },
};

/**
 * Install-wide preferences, shared by the last setup step and the admin settings page.
 */
export default function PreferencesForm({
    timezone,
    timezones,
    guestBrowsing,
    registrationMode,
    registrationModes,
    hasTmdbApiKey,
    form,
    submitLabel,
    allowClearTmdbKey = false,
}: PreferencesFormProps) {
    const [guestBrowsingEnabled, setGuestBrowsingEnabled] =
        useState(guestBrowsing);
    const [clearTmdbKey, setClearTmdbKey] = useState(false);
    const canClearTmdbKey = allowClearTmdbKey && hasTmdbApiKey;

    return (
        <Form
            {...form}
            options={{ preserveScroll: true }}
            resetOnSuccess={['tmdb_api_key']}
            onSuccess={() => setClearTmdbKey(false)}
            className="flex flex-col gap-8"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid gap-2">
                        <Label htmlFor="timezone">Time zone</Label>
                        <Input
                            id="timezone"
                            name="timezone"
                            list="timezone-options"
                            defaultValue={timezone}
                            required
                            autoComplete="off"
                            spellCheck={false}
                            placeholder="Europe/Copenhagen"
                            aria-describedby="timezone-help"
                        />
                        <datalist id="timezone-options">
                            {timezones.map((option) => (
                                <option key={option} value={option} />
                            ))}
                        </datalist>
                        <p
                            id="timezone-help"
                            className="text-sm text-muted-foreground"
                        >
                            Start typing to search. Used for date rules such as
                            "aired before today".
                        </p>
                        <InputError message={errors.timezone} />
                    </div>

                    <div className="grid gap-2">
                        <input
                            type="hidden"
                            name="guest_browsing"
                            value={guestBrowsingEnabled ? '1' : '0'}
                        />
                        <div className="flex items-start gap-3">
                            <Checkbox
                                id="guest_browsing"
                                checked={guestBrowsingEnabled}
                                onCheckedChange={(checked) =>
                                    setGuestBrowsingEnabled(checked === true)
                                }
                                aria-describedby="guest_browsing-help"
                            />
                            <div className="grid gap-1.5">
                                <Label htmlFor="guest_browsing">
                                    Guest browsing
                                </Label>
                                <p
                                    id="guest_browsing-help"
                                    className="text-sm text-muted-foreground"
                                >
                                    Visitors who are not signed in can browse
                                    the catalog.
                                </p>
                            </div>
                        </div>
                        <InputError message={errors.guest_browsing} />
                    </div>

                    <fieldset className="grid gap-2">
                        <legend className="mb-2 text-sm font-medium">
                            Registration
                        </legend>
                        {registrationModes.map((mode) => (
                            <label
                                key={mode}
                                className="flex cursor-pointer items-start gap-3 rounded-md border p-3 has-checked:border-primary has-checked:bg-accent/50"
                            >
                                <input
                                    type="radio"
                                    name="registration_mode"
                                    value={mode}
                                    defaultChecked={mode === registrationMode}
                                    className="mt-0.5 size-4 shrink-0 accent-primary"
                                />
                                <span className="grid gap-1">
                                    <span className="text-sm leading-none font-medium">
                                        {registrationModeOptions[mode].label}
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        {
                                            registrationModeOptions[mode]
                                                .description
                                        }
                                    </span>
                                </span>
                            </label>
                        ))}
                        <InputError message={errors.registration_mode} />
                    </fieldset>

                    <div className="grid gap-2">
                        <Label htmlFor="tmdb_api_key">
                            TMDB API key (optional)
                        </Label>
                        <PasswordInput
                            id="tmdb_api_key"
                            name="tmdb_api_key"
                            autoComplete="off"
                            disabled={clearTmdbKey}
                            placeholder={
                                hasTmdbApiKey
                                    ? 'Leave empty to keep the saved key'
                                    : 'Paste your TMDB API key'
                            }
                            aria-describedby="tmdb_api_key-help"
                        />
                        <div
                            id="tmdb_api_key-help"
                            className="grid gap-1 text-sm text-muted-foreground"
                        >
                            {hasTmdbApiKey && (
                                <p>A key is saved; leave empty to keep it.</p>
                            )}
                            <p>
                                Get a free key in your{' '}
                                <a
                                    href="https://www.themoviedb.org/settings/api"
                                    target="_blank"
                                    rel="noreferrer"
                                    className="text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! dark:decoration-neutral-500"
                                >
                                    TMDB account settings
                                </a>
                                . Without a key, the missing-episode, collection
                                and search features stay off.
                            </p>
                        </div>
                        <InputError message={errors.tmdb_api_key} />

                        {canClearTmdbKey && (
                            <>
                                <input
                                    type="hidden"
                                    name="clear_tmdb_api_key"
                                    value={clearTmdbKey ? '1' : '0'}
                                />
                                <div className="mt-2 flex items-center gap-3">
                                    <Checkbox
                                        id="clear_tmdb_api_key"
                                        checked={clearTmdbKey}
                                        onCheckedChange={(checked) =>
                                            setClearTmdbKey(checked === true)
                                        }
                                    />
                                    <Label htmlFor="clear_tmdb_api_key">
                                        Remove the saved key
                                    </Label>
                                </div>
                                <InputError
                                    message={errors.clear_tmdb_api_key}
                                />
                            </>
                        )}
                    </div>

                    <div className="flex items-center gap-4">
                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            {submitLabel}
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}
