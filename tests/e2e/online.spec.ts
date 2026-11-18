import { expect, test } from '@playwright/test';
import {
    endMatch,
    headline,
    login,
    pawns,
    prepare,
    tapSquare,
} from './support';

test('two players on two devices see each other’s moves live', async ({
    browser,
}) => {
    const [southAccount, northAccount] = prepare();
    const south = await login(browser, southAccount);
    const north = await login(browser, northAccount);

    // South opens an online match; North's lobby updates without a reload.
    await south.getByRole('link', { name: /Luzeri pobedjuju/ }).click();
    await south.getByRole('button', { name: 'Online, 2 players' }).click();
    await expect(
        south.getByText('You have a seat. Waiting for the others'),
    ).toBeVisible();
    await expect(north.getByText('A seat is free — join in')).toBeVisible();

    // North takes the last seat: both land on the board.
    await north.getByRole('link', { name: /Luzeri pobedjuju/ }).click();
    await north.getByRole('button', { name: 'Take a seat' }).click();
    await expect(north).toHaveURL(/\/matches\/\d+/);
    await expect(south).toHaveURL(/\/matches\/\d+/);

    await expect(headline(south)).toHaveText('Your move');
    await expect(headline(north)).toHaveText('South to move');
    await expect(south.locator('[role=timer]')).toBeVisible();
    await expect(north.getByRole('radio', { name: 'Move' })).toHaveCount(0); // not North's turn

    // Moves arrive on the other screen in well under a second.
    for (const [mover, watcher, square] of [
        [south, north, 'e2'],
        [north, south, 'e8'],
        [south, north, 'e3'],
    ] as const) {
        const started = Date.now();
        await tapSquare(mover, square);
        await expect(headline(watcher)).toHaveText('Your move', {
            timeout: 2_000,
        });
        expect(Date.now() - started).toBeLessThan(1_000);
    }
    expect(await pawns(north)).toMatchObject({ South: 'e3', North: 'e8' });

    // Ending the match reaches the other player immediately.
    await endMatch(south);
    await expect(headline(north)).toHaveText('Match ended by its creator');
});
