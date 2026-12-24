import { Head } from '@inertiajs/react';
import PreferencesForm from '@/components/preferences-form';
import type { PreferencesFormProps } from '@/components/preferences-form';
import SetupLayout from '@/layouts/setup-layout';
import type { SetupLayoutOptions } from '@/layouts/setup-layout';
import { update } from '@/routes/setup/preferences';

type Props = Omit<
    PreferencesFormProps,
    'form' | 'submitLabel' | 'allowClearTmdbKey'
>;

export default function SetupPreferences({
    timezone,
    timezones,
    guestBrowsing,
    registrationMode,
    registrationModes,
    hasTmdbApiKey,
}: Props) {
    return (
        <>
            <Head title="Preferences" />
            <PreferencesForm
                timezone={timezone}
                timezones={timezones}
                guestBrowsing={guestBrowsing}
                registrationMode={registrationMode}
                registrationModes={registrationModes}
                hasTmdbApiKey={hasTmdbApiKey}
                form={update.form()}
                submitLabel="Finish setup"
            />
        </>
    );
}

SetupPreferences.layout = [
    SetupLayout,
    {
        step: 'preferences',
        title: 'Preferences',
        description:
            'Choose how this server behaves. Admins can change these later in the settings.',
    } satisfies SetupLayoutOptions,
];
