/**
 * Database servers setup can switch to (DatabaseConfigurator::DRIVERS).
 */
export type DatabaseDriver = 'mariadb' | 'mysql' | 'pgsql';

const driverLabels: Record<string, string> = {
    sqlite: 'SQLite',
    mariadb: 'MariaDB',
    mysql: 'MySQL',
    pgsql: 'PostgreSQL',
};

export const defaultPorts: Record<DatabaseDriver, string> = {
    mariadb: '3306',
    mysql: '3306',
    pgsql: '5432',
};

export function driverLabel(driver: string): string {
    return driverLabels[driver] ?? driver;
}
