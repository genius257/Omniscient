import { Form } from '@inertiajs/react';
import SyncController from '@/actions/App/Http/Controllers/Admin/SyncController';
import { startSync } from '@/components/admin/sync/start-sync';
import SyncSplitButton from '@/components/admin/sync/sync-split-button';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import type { SyncSchedule } from '@/types';

type Props = {
    schedule: SyncSchedule;
    /** False when no library with sync on is idle. */
    canSyncAll: boolean;
};

/**
 * The sync schedule form, with "Sync all now" on the right.
 */
export default function SyncScheduleCard({ schedule, canSyncAll }: Props) {
    const syncAll = (full: boolean) =>
        startSync(SyncController.store.url(), full, () => true);

    return (
        <Card className="gap-4 py-4">
            <div className="flex flex-wrap items-start justify-between gap-4 px-4">
                <Form
                    {...SyncController.updateSchedule.form()}
                    options={{ preserveScroll: true }}
                    className="grid gap-3"
                >
                    {({ processing, errors }) => (
                        <>
                            <h3 className="font-medium">Schedule</h3>

                            <div className="flex flex-wrap items-start gap-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="sync-interval">
                                        Incremental sync
                                    </Label>
                                    <Select
                                        name="interval_minutes"
                                        defaultValue={String(
                                            schedule.intervalMinutes,
                                        )}
                                    >
                                        <SelectTrigger
                                            id="sync-interval"
                                            className="w-44"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {schedule.intervals.map(
                                                (interval) => (
                                                    <SelectItem
                                                        key={interval.value}
                                                        value={String(
                                                            interval.value,
                                                        )}
                                                    >
                                                        {interval.label}
                                                    </SelectItem>
                                                ),
                                            )}
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        message={errors.interval_minutes}
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="sync-full-time">
                                        Daily full sync at
                                    </Label>
                                    <Input
                                        id="sync-full-time"
                                        type="time"
                                        name="full_sync_time"
                                        defaultValue={schedule.fullSyncTime}
                                        required
                                        className="w-32"
                                    />
                                    <InputError
                                        message={errors.full_sync_time}
                                    />
                                </div>

                                {/* Lines the button up with the fields below their labels. */}
                                <Button
                                    type="submit"
                                    variant="secondary"
                                    disabled={processing}
                                    className="mt-5.5"
                                >
                                    {processing && <Spinner />}
                                    Save
                                </Button>
                            </div>

                            <p className="text-sm text-muted-foreground">
                                Times use the install's time zone (
                                {schedule.timezone}).
                            </p>
                        </>
                    )}
                </Form>

                <SyncSplitButton
                    label="Sync all now"
                    fullLabel="Full sync all now"
                    onSync={syncAll}
                    disabled={!canSyncAll}
                    variant="default"
                    size="default"
                />
            </div>
        </Card>
    );
}
