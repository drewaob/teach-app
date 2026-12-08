// Web preview only: the browser has no secure enclave, so the session lives in sessionStorage (cleared when the tab closes).
export const secureGet = async (k: string) => globalThis.sessionStorage?.getItem(k) ?? null;
export const secureSet = async (k: string, v: string) => void globalThis.sessionStorage?.setItem(k, v);
export const secureDelete = async (k: string) => void globalThis.sessionStorage?.removeItem(k);
