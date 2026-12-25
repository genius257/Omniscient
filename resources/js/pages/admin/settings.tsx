import { Head } from '@inertiajs/react';
import SettingsController from '@/actions/App/Http/Controllers/Admin/SettingsController';
import Heading from '@/components/heading';
import PreferencesForm from '@/components/preferences-form';
import AdminLayout from '@/layouts/admin/layout';
import AppLayout from '@/layouts/app-layout';
import { index as serversIndex } from '@/routes/admin/servers';
import { edit } from '@/routes/admin/settings';
import type { RegistrationMode } from '@/types';

type Props = {
    timezone: string;
    timezones: string[];
    guestBrowsing: boolean;
    registrationMode: RegistrationMode;
    registrationModes: RegistrationMode[];
    hasTmdbApiKey: boolean;
};

export default function AdminSettings({
    timezone,
    timezones,
    guestBrowsing,
    registrationMode,
    registrationModes,
    hasTmdbApiKey,
}: Props) {
    return (
        <>
            <Head title="Admin settings" />

            <h1 className="sr-only">Admin settings</h1>

            <div className="max-w-xl space-y-6">
                <Heading
                    variant="small"
                    title="Settings"
                    description="Install-wide settings for everyone who uses Omniscient"
                />

                <PreferencesForm
                    timezone={timezone}
                    timezones={timezones}
                    guestBrowsing={guestBrowsing}
                    registrationMode={registrationMode}
                    registrationModes={registrationModes}
                    hasTmdbApiKey={hasTmdbApiKey}
                    form={SettingsController.update.form()}
                    submitLabel="Save settings"
                    allowClearTmdbKey
                />
            </div>
        </>
    );
}

AdminSettings.layout = [
    [
        AppLayout,
        {
            breadcrumbs: [
                { title: 'Admin', href: serversIndex() },
                { title: 'Settings', href: edit() },
            ],
        },
    ],
    AdminLayout,
];
