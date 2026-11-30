// SmartSchool mobile skeleton. Setup: `cd mobile && npm install && npx expo start`.
// Set the school's API address in app.json → expo.extra.apiUrl. API reference: docs/MOBILE_API.md.
import { useEffect, useState } from 'react';
import { ActivityIndicator, FlatList, Pressable, SafeAreaView, StyleSheet, Text, TextInput, View } from 'react-native';
import { StatusBar } from 'expo-status-bar';
import * as SecureStore from 'expo-secure-store';
import Constants from 'expo-constants';

const API = Constants.expoConfig?.extra?.apiUrl ?? '';

async function api(path, { token, method = 'GET', body } = {}) {
  const res = await fetch(API + path, {
    method,
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) },
    body: body ? JSON.stringify(body) : undefined,
  });
  if (res.status === 204) return null;
  const json = await res.json().catch(() => ({}));
  if (!res.ok) throw new Error(json.errors ? Object.values(json.errors)[0][0] : json.message || 'Something went wrong.');
  return json;
}

function Login({ onToken }) {
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  async function submit() {
    setBusy(true); setError('');
    try {
      const { token } = await api('/login', { method: 'POST', body: { email, password, device_name: 'SmartSchool app' } });
      await SecureStore.setItemAsync('token', token);
      onToken(token);
    } catch (e) { setError(e.message); } finally { setBusy(false); }
  }

  return (
    <View style={s.box}>
      <Text style={s.h1}>Sign in</Text>
      <TextInput style={s.input} placeholder="Email" autoCapitalize="none" keyboardType="email-address" value={email} onChangeText={setEmail} />
      <TextInput style={s.input} placeholder="Password" secureTextEntry value={password} onChangeText={setPassword} />
      {error ? <Text style={s.error}>{error}</Text> : null}
      <Pressable style={[s.button, busy && s.disabled]} disabled={busy} onPress={submit} accessibilityRole="button">
        <Text style={s.buttonText}>{busy ? 'Signing in…' : 'Sign in'}</Text>
      </Pressable>
    </View>
  );
}

function Home({ token, onLogout }) {
  const [me, setMe] = useState(null);
  const [news, setNews] = useState([]);
  const [error, setError] = useState('');

  useEffect(() => {
    Promise.all([api('/me', { token }), api('/announcements', { token })])
      .then(([m, a]) => { setMe(m); setNews(a.data); })
      .catch((e) => setError(e.message));
  }, [token]);

  async function logout() {
    await api('/logout', { token, method: 'POST' }).catch(() => {});
    await SecureStore.deleteItemAsync('token');
    onLogout();
  }

  if (error) return <View style={s.box}><Text style={s.error}>{error}</Text><Pressable style={s.button} onPress={logout}><Text style={s.buttonText}>Sign out</Text></Pressable></View>;
  if (!me) return <ActivityIndicator style={{ marginTop: 48 }} />;
  return (
    <View style={s.box}>
      <Text style={s.h1}>Hi, {me.user.name}</Text>
      {me.students.map((st) => <Text key={st.id} style={s.muted}>{st.name} · {st.section ?? 'No section yet'}</Text>)}
      <Text style={s.h2}>Announcements</Text>
      <FlatList data={news} keyExtractor={(a) => String(a.id)} ListEmptyComponent={<Text style={s.muted}>No announcements.</Text>}
        renderItem={({ item }) => <View style={s.card}><Text style={s.bold}>{item.title}</Text><Text>{item.body}</Text></View>} />
      <Pressable style={s.button} onPress={logout} accessibilityRole="button"><Text style={s.buttonText}>Sign out</Text></Pressable>
    </View>
  );
}

export default function App() {
  const [token, setToken] = useState(undefined);
  useEffect(() => { SecureStore.getItemAsync('token').then((t) => setToken(t ?? null)); }, []);
  return (
    <SafeAreaView style={{ flex: 1 }}>
      <StatusBar style="auto" />
      {token === undefined ? <ActivityIndicator style={{ marginTop: 48 }} />
        : token ? <Home token={token} onLogout={() => setToken(null)} /> : <Login onToken={setToken} />}
    </SafeAreaView>
  );
}

const s = StyleSheet.create({
  box: { flex: 1, padding: 16, gap: 12 },
  h1: { fontSize: 24, fontWeight: '600' },
  h2: { fontSize: 18, fontWeight: '600', marginTop: 12 },
  input: { minHeight: 44, borderWidth: 1, borderColor: '#cbd5e1', borderRadius: 8, paddingHorizontal: 12 },
  button: { minHeight: 44, borderRadius: 8, backgroundColor: '#0f766e', alignItems: 'center', justifyContent: 'center' },
  disabled: { opacity: 0.6 },
  buttonText: { color: '#fff', fontWeight: '600' },
  error: { color: '#b91c1c' },
  muted: { color: '#475569' },
  card: { paddingVertical: 8, borderBottomWidth: 1, borderBottomColor: '#e2e8f0' },
  bold: { fontWeight: '600' },
});
