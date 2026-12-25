/**
 * "Linux · Version 1.41.3", leaving out whatever Plex did not report.
 */
export function serverDetails(server: {
    platform: string | null;
    version: string | null;
}): string {
    return [server.platform, server.version && `Version ${server.version}`]
        .filter(Boolean)
        .join(' · ');
}
