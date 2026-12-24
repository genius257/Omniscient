import { router } from '@inertiajs/react';
import { Check, Copy } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useClipboard } from '@/hooks/use-clipboard';

type Props = {
    inviteUrl: string | null;
};

/**
 * Shows a freshly created invite link once. Closing it removes the link from the page (and its history entry).
 */
export default function InviteLinkDialog({ inviteUrl }: Props) {
    const [copiedText, copy] = useClipboard();
    const isCopied = inviteUrl !== null && copiedText === inviteUrl;

    const handleOpenChange = (open: boolean) => {
        if (!open) {
            router.replaceProp('inviteUrl', null);
        }
    };

    return (
        <Dialog open={inviteUrl !== null} onOpenChange={handleOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Invite link created</DialogTitle>
                    <DialogDescription>
                        Send this link to the person you are inviting. It works
                        once and is shown only once: copy it now.
                    </DialogDescription>
                </DialogHeader>

                <div className="grid gap-2">
                    <Label htmlFor="invite-url" className="sr-only">
                        Invite link
                    </Label>
                    <div className="flex gap-2">
                        <Input
                            id="invite-url"
                            readOnly
                            value={inviteUrl ?? ''}
                            onFocus={(event) => event.currentTarget.select()}
                        />
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => {
                                if (inviteUrl !== null) {
                                    void copy(inviteUrl);
                                }
                            }}
                        >
                            {isCopied ? <Check /> : <Copy />}
                            {isCopied ? 'Copied' : 'Copy'}
                        </Button>
                    </div>
                </div>

                <DialogFooter>
                    <DialogClose asChild>
                        <Button type="button">Done</Button>
                    </DialogClose>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
