// utils/credentials.js
import * as SecureStore from 'expo-secure-store';
import { storeData, getData, removeData } from './storage';

const KEY_EMAIL = 'rememberedEmail';
const KEY_PASSWORD = 'rememberedPassword';
const KEY_FLAG = 'rememberMeFlag';

export const saveCredentials = async (email, password) => {
  try {
    await storeData(KEY_EMAIL, email);
    await SecureStore.setItemAsync(KEY_PASSWORD, password);
    await storeData(KEY_FLAG, true);
  } catch (e) {
    console.error('saveCredentials error:', e);
  }
};

export const loadCredentials = async () => {
  try {
    const remember = await getData(KEY_FLAG);
    if (!remember) return null;

    const email = await getData(KEY_EMAIL);
    const password = await SecureStore.getItemAsync(KEY_PASSWORD);

    if (!email || !password) return null;
    return { email, password };
  } catch (e) {
    console.error('loadCredentials error:', e);
    return null;
  }
};

export const clearCredentials = async () => {
  try {
    await removeData(KEY_EMAIL);
    await removeData(KEY_FLAG);
    await SecureStore.deleteItemAsync(KEY_PASSWORD);
  } catch (e) {
    console.error('clearCredentials error:', e);
  }
};