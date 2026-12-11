export function christmasGiftCents(price: number, percentage: number, gift: number): number {
    const cents = Math.round(price * 100);
    const offer = cents - Math.floor((cents * percentage + 50) / 100);
    return offer - gift >= 50 ? gift : 0;
}
