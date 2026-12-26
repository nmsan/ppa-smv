import path from 'node:path';

export const root = path.resolve(import.meta.dirname, '../..');

export const port = Number(process.env.E2E_PORT ?? 8765);
export const baseURL = `http://127.0.0.1:${port}`;

// The browser tests get their own database file. They wipe and reseed it on
// every run, so it must never be the local database.sqlite.
export const database = path.join(root, 'database', 'e2e.sqlite');

/** Environment for every PHP process the tests start. Real env vars beat .env. */
export const phpEnv: Record<string, string> = {
    APP_ENV: 'local',
    APP_DEBUG: 'true',
    APP_URL: baseURL,
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: database,
    MAIL_MAILER: 'array',
    QUEUE_CONNECTION: 'sync',
    BCRYPT_ROUNDS: '4',
    PHP_CLI_SERVER_WORKERS: '4',
};
