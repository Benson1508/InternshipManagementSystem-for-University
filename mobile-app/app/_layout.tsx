import { useState } from 'react';
import { Stack } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { Image, StyleSheet, Text, View } from 'react-native';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { SiteIdentityProvider, useSiteIdentity } from '../components/SiteIdentityProvider';

export default function RootLayout() {
  return (
    <SafeAreaProvider>
      <SiteIdentityProvider>
        <SiteStack />
      </SiteIdentityProvider>
    </SafeAreaProvider>
  );
}

function SiteStack() {
  const { site } = useSiteIdentity();
  const [failedLogoUrl, setFailedLogoUrl] = useState('');

  return (
    <>
      <StatusBar style="dark" />
      <Stack screenOptions={{
        headerShown: true,
        headerBackVisible: false,
        headerTitleAlign: 'left',
        headerStyle: { backgroundColor: '#F7F9FC' },
        headerShadowVisible: false,
        headerTitle: () => <View style={styles.brandTitle}>
          {site.logo_url && failedLogoUrl !== site.logo_url
            ? <Image key={site.logo_url} onError={() => setFailedLogoUrl(site.logo_url)} resizeMode="contain" source={{ uri: site.logo_url }} style={styles.logo} />
            : <View style={styles.logoFallback}><Text style={styles.logoFallbackText}>{site.name.slice(0, 2).toUpperCase()}</Text></View>}
          <Text numberOfLines={1} style={styles.siteName}>{site.name}</Text>
        </View>,
      }} />
    </>
  );
}

const styles = StyleSheet.create({
  brandTitle: { alignItems: 'center', flexDirection: 'row', gap: 10, maxWidth: 340 },
  logo: { height: 40, maxWidth: 150, width: 100 },
  logoFallback: { alignItems: 'center', backgroundColor: '#3E6291', borderRadius: 8, height: 40, justifyContent: 'center', width: 40 },
  logoFallbackText: { color: '#FFFFFF', fontSize: 15, fontWeight: '700' },
  siteName: { color: '#2F3B52', flexShrink: 1, fontSize: 13, fontWeight: '800' },
});
