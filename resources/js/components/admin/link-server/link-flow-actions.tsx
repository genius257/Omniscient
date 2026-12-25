import { router } from '@inertiajs/react';
import { RotateCcw } from 'lucide-react';
import { useState } from 'react';
import LinkServerController from '@/actions/App/Http/Controllers/Admin/LinkServerController';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

/**
 * "Start over" and "Cancel" for every step of the link flow. Both forget the flow on the server;
 * "Start over" comes back to the sign-in step, "Cancel" goes back to the servers list.
 */
export default function LinkFlowActions() {
    const [pendingAction, setPendingAction] = useState<
        'restart' | 'cancel' | null
    >(null);

    const leave = (action: 'restart' | 'cancel') => {
        router.delete(LinkServerController.cancel.url(), {
            data: action === 'restart' ? { restart: 1 } : {},
            onStart: () => setPendingAction(action),
            onFinish: () => setPendingAction(null),
        });
    };

    return (
        <div className="flex flex-wrap gap-2 border-t pt-4">
            <Button
                type="button"
                variant="outline"
                disabled={pendingAction !== null}
                onClick={() => leave('restart')}
            >
                {pendingAction === 'restart' ? <Spinner /> : <RotateCcw />}
                Start over
            </Button>
            <Button
                type="button"
                variant="ghost"
                disabled={pendingAction !== null}
                onClick={() => leave('cancel')}
            >
                {pendingAction === 'cancel' && <Spinner />}
                Cancel
            </Button>
        </div>
    );
}
