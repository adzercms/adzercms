const YEAR = 31536000;

export const remember = (pair, on) => {
    document.cookie = `${pair}; path=/; max-age=${on ? YEAR : 0}; SameSite=Lax${location.protocol === 'https:' ? '; Secure' : ''}`;
};
