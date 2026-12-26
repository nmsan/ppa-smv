import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';

import { database, phpEnv, root } from './support/env';

function run(command: string, args: string[]): string {
    return execFileSync(command, args, {
        cwd: root,
        env: { ...process.env, ...phpEnv },
        encoding: 'utf8',
        stdio: ['ignore', 'pipe', 'inherit'],
    });
}

export default function globalSetup(): void {
    // A cached config ignores the env vars above, and the tests would then
    // migrate:fresh whatever database it names.
    if (fs.existsSync(path.join(root, 'bootstrap/cache/config.php'))) {
        throw new Error('Config is cached. Run `php artisan config:clear` before the browser tests.');
    }

    fs.writeFileSync(database, '');

    const used = run('php', ['artisan', 'tinker', '--execute', "echo config('database.connections.sqlite.database');"]).trim();
    if (path.resolve(used) !== database) {
        throw new Error(`Refusing to reset ${used}: the browser tests only reset ${database}.`);
    }

    run('php', ['artisan', 'migrate:fresh', '--seed', '--force', '--no-interaction']);

    // The page loads the built assets unless a Vite dev server is running (public/hot).
    if (!process.env.E2E_SKIP_BUILD && !fs.existsSync(path.join(root, 'public/hot'))) {
        run('npm', ['run', 'build']);
    }
}
