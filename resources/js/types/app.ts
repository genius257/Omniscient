/**
 * The shared `app` prop: facts about this Omniscient install.
 */
export type AppInfo = {
    version: string;
    repositoryUrl: string;
    bugReportUrl: string;
};

export type RegistrationMode = 'open' | 'invite' | 'closed';
