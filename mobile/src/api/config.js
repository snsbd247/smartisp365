// API এর বেস URL — app.json এর extra থেকে পড়া হয়, কোডে লেখা নয়
import Constants from 'expo-constants';

const extra = Constants.expoConfig?.extra ?? {};

export const API_URL = (__DEV__ && extra.devApiUrl) || extra.apiUrl;
