import { router } from 'expo-router';
import { Pressable, StyleSheet, Text } from 'react-native';

type FallbackRoute = '/employer-dashboard' | '/employer-applications';

export default function EmployerBackButton({ label = 'Employer dashboard', fallback = '/employer-dashboard' }: { label?: string; fallback?: FallbackRoute }) {
  const goBack = () => {
    if (router.canGoBack()) {
      router.back();
    } else {
      router.replace(fallback);
    }
  };

  return <Pressable accessibilityLabel={`Back to ${label.toLowerCase()}`} accessibilityRole="button" onPress={goBack} style={({ pressed }) => [styles.button, pressed && styles.pressed]}>
    <Text style={styles.arrow}>‹</Text>
    <Text style={styles.label}>{label}</Text>
  </Pressable>;
}

const styles = StyleSheet.create({
  button: { alignItems: 'center', alignSelf: 'flex-start', backgroundColor: '#FFFFFF', borderColor: '#E3E9F0', borderRadius: 7, borderWidth: 1, flexDirection: 'row', minHeight: 40, marginBottom: 18, paddingHorizontal: 11 },
  pressed: { opacity: 0.72 },
  arrow: { color: '#4F9A94', fontSize: 20, lineHeight: 22, marginRight: 5 },
  label: { color: '#4F9A94', fontSize: 11, fontWeight: '700' },
});