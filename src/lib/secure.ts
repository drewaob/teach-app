import * as SecureStore from 'expo-secure-store';

export const secureGet = (k: string) => SecureStore.getItemAsync(k);
export const secureSet = (k: string, v: string) => SecureStore.setItemAsync(k, v);
export const secureDelete = (k: string) => SecureStore.deleteItemAsync(k);
