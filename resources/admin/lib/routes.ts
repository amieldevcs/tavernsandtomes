// Every address of the panel in one place. The same as routes/admin.php.
const base = '/dev_admin';

export const routes = {
    dashboard: base,
    login: `${base}/login`,
    logout: `${base}/logout`,
    users: `${base}/users`,
    user: (id: number) => `${base}/users/${id}`,
    campaigns: `${base}/campaigns`,
    campaign: (id: string) => `${base}/campaigns/${id}`,
    characters: `${base}/characters`,
    sessions: `${base}/sessions`,
    homebrew: `${base}/homebrew`,
    compendium: (type: string) => `${base}/compendium/${type}`,
    compendiumRow: (type: string, id: number) => `${base}/compendium/${type}/${id}`,
    compendiumDeleted: (id: number) => `${base}/compendium/deleted/${id}`,
    commands: `${base}/commands`,
};
