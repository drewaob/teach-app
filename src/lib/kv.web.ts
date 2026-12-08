const ls = () => globalThis.localStorage;

const Storage = {
  getItem: async (k: string) => ls()?.getItem(k) ?? null,
  setItem: async (k: string, v: string) => void ls()?.setItem(k, v),
  removeItem: async (k: string) => void ls()?.removeItem(k),
};

export default Storage;
