import { execSync } from 'node:child_process';
import { expect } from '@playwright/test';
import type { Browser, Page } from '@playwright/test';

export type Account = { email: string; password: string };

/**
 * Frees the game room and returns three fresh E2E logins (`php artisan e2e:prepare`,
 * local only). Runs through Docker by default; override with E2E_PREPARE_CMD.
 */
export function prepare(): Account[] {
    const cmd =
        process.env.E2E_PREPARE_CMD ??
        'docker compose exec -T app php artisan e2e:prepare';
    const out =
        execSync(cmd, { encoding: 'utf8' }).trim().split('\n').pop() ?? '';

    return (JSON.parse(out) as { users: Account[] }).users;
}

/** A fresh browser session (own cookies) logged in as `account`, landing in the lobby. */
export async function login(browser: Browser, account: Account): Promise<Page> {
    const context = await browser.newContext();
    const page = await context.newPage();
    await page.goto('/login');
    await page.getByLabel('Email address').fill(account.email);
    await page.getByLabel('Password', { exact: true }).fill(account.password);
    await page.getByRole('button', { name: 'Log in' }).click();
    await expect(page).toHaveURL(/\/lobby$/);

    return page;
}

// Board geometry, mirroring resources/js/lib/game/geometry.ts (viewBox incl. 3-unit padding).
const CELL = 10;
const STEP = 12.5;
const PAD = 3;
const VIEW = 9 * CELL + 8 * 2.5 + 2 * PAD;
const FILES = 'abcdefghi';

function boardPoint(square: string, dx = 0, dy = 0) {
    const col = FILES.indexOf(square[0]);
    const row = Number(square.slice(1)) - 1;

    return {
        x: PAD + col * STEP + CELL / 2 + dx,
        y: PAD + (8 - row) * STEP + CELL / 2 + dy,
    };
}

async function tapBoard(page: Page, p: { x: number; y: number }) {
    // Touch taps use viewport coordinates: make sure the whole board is on screen first.
    await page.locator('svg[role="group"]').scrollIntoViewIfNeeded();
    const box = await page.locator('svg[role="group"]').boundingBox();
    if (!box) {
        throw new Error('board not visible');
    }
    const scale = box.width / VIEW;
    await page.touchscreen.tap(box.x + p.x * scale, box.y + p.y * scale);
}

export const board = (page: Page) => page.locator('svg[role="group"]');

/** Tap a square in Move mode. */
export function tapSquare(page: Page, square: string) {
    return tapBoard(page, boardPoint(square));
}

/** Tap near a wall in Wall mode: a quarter along it from its centre (see wallAt()). */
export function tapWall(page: Page, wall: string) {
    // the wall's centre is the groove intersection up-right of its anchor square
    const half = CELL / 2 + 1.25;
    const along = wall.endsWith('h')
        ? { dx: half - CELL / 2, dy: -half }
        : { dx: half, dy: -half - CELL / 2 };

    return tapBoard(page, boardPoint(wall.slice(0, -1), along.dx, along.dy));
}

export const headline = (page: Page) => page.getByRole('heading', { level: 1 });

/** Where each pawn is, from the board's accessible titles ("South on e1"). */
export async function pawns(page: Page): Promise<Record<string, string>> {
    const titles = await page
        .locator('svg[role="group"] title')
        .allTextContents();

    return Object.fromEntries(
        titles.map((t) => [t.split(' on ')[0], t.split(' on ')[1]]),
    );
}

/** Ends whatever match the given creator page is on, via the confirmation modal. */
export async function endMatch(page: Page) {
    await page.getByRole('button', { name: 'End this match' }).click();
    const modal = page.getByRole('dialog', { name: 'End this match?' });
    await expect(modal).toBeVisible();
    await modal.getByRole('button', { name: 'End match' }).click();
    await expect(page).toHaveURL(/\/games\//);
    await expect(modal).toBeHidden();
}
