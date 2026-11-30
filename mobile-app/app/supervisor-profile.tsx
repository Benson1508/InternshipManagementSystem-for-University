import { router } from 'expo-router';
import { useEffect, useState, type ReactNode } from 'react';
import { Alert, Image, Pressable, SafeAreaView, ScrollView, StyleSheet, Text, View } from 'react-native';
import * as DocumentPicker from 'expo-document-picker';
import { getSupervisorProfile, getUploadedAssetUrl, removeSupervisorProfilePhoto, uploadSupervisorProfilePhoto } from '../lib/api';

type Profile = {
  full_name: string;
  title: string | null;
  email: string;
  phone: string | null;
  staff_id: string | null;
  department: string | null;
  status: string;
  faculty_name: string | null;
  login_email: string | null;
  account_status: string | null;
  account_created_at: string | null;
  profile_photo: string | null;
};
const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#C4884B', line: '#E3E9F0', danger: '#B42318' };

export default function SupervisorProfileScreen() {
  const [profile, setProfile] = useState<Profile | null>(null);
  const [stats, setStats] = useState({ active_assignments: 0, pending_periods: 0, done_periods: 0 });
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);
  const [message, setMessage] = useState('');
  useEffect(() => {
    getSupervisorProfile()
      .then((response) => { setProfile(response.profile); setStats(response.stats); })
      .catch((requestError) => setError(requestError instanceof Error ? requestError.message : 'Unable to load profile.'))
      .finally(() => setLoading(false));
  }, []);

  const uploadPhoto = async () => {
    const selected = await DocumentPicker.getDocumentAsync({ type: ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], copyToCacheDirectory: true });
    if (selected.canceled || !selected.assets[0]) return;
    const image = selected.assets[0];
    try {
      const result = await uploadSupervisorProfilePhoto({ uri: image.uri, name: image.name, type: image.mimeType || 'image/jpeg', file: image.file });
      setProfile((current) => current ? { ...current, profile_photo: result.profile_photo } : current);
      setMessage(result.message);
      setError('');
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Profile photo upload failed.');
    }
  };
  const deletePhoto = () => {
    Alert.alert('Remove profile photo?', 'Your initials will appear on your dashboard.', [
      { text: 'Cancel', style: 'cancel' },
      { text: 'Remove', style: 'destructive', onPress: async () => {
        try {
          const result = await removeSupervisorProfilePhoto();
          setProfile((current) => current ? { ...current, profile_photo: null } : current);
          setMessage(result.message);
          setError('');
        } catch (requestError) {
          setError(requestError instanceof Error ? requestError.message : 'Profile photo removal failed.');
        }
      } },
    ]);
  };

  return <SafeAreaView style={styles.safe}><ScrollView contentContainerStyle={styles.content}>
    <Pressable onPress={() => router.back()}><Text style={styles.back}>‹ Dashboard</Text></Pressable>
    <Text style={styles.kicker}>SUPERVISOR ACCOUNT</Text><Text style={styles.title}>My profile</Text>
    {loading ? <Text style={styles.meta}>Loading profile...</Text> : null}
    {error ? <Text accessibilityRole="alert" style={styles.error}>{error}</Text> : null}
    {profile ? <>
      <View style={styles.identity}>
        <View style={styles.avatar}>
          {profile.profile_photo
            ? <Image source={{ uri: getUploadedAssetUrl('avatars', profile.profile_photo) }} style={styles.avatarImage} />
            : <Text style={styles.initial}>{profile.full_name.charAt(0).toUpperCase()}</Text>}
        </View>
        <View style={styles.identityCopy}><Text style={styles.name}>{[profile.title, profile.full_name].filter(Boolean).join(' ')}</Text><Text style={styles.meta}>{profile.department || 'Department not set'}</Text><Text style={styles.meta}>{profile.faculty_name || 'No faculty assigned'}</Text></View>
        <Text style={[styles.status, profile.status === 'active' ? styles.active : styles.inactive]}>{profile.status}</Text>
      </View>
      <View style={styles.photoActions}>
        <Pressable accessibilityRole="button" onPress={uploadPhoto} style={styles.photoButton}><Text style={styles.photoButtonText}>{profile.profile_photo ? 'Change photo' : 'Upload photo'}</Text></Pressable>
        {profile.profile_photo ? <Pressable accessibilityRole="button" onPress={deletePhoto} style={[styles.photoButton, styles.removeButton]}><Text style={styles.removeButtonText}>Remove</Text></Pressable> : null}
      </View>
      {message ? <Text style={styles.success}>{message}</Text> : null}
      <View style={styles.stats}>
        <Stat label="Active assignments" value={stats.active_assignments} />
        <Stat label="Pending" value={stats.pending_periods} />
        <Stat label="Confirmed" value={stats.done_periods} />
      </View>
      <Section title="Contact details">
        <Detail label="Title" value={profile.title} />
        <Detail label="Full name" value={profile.full_name} />
        <Detail label="Email" value={profile.email} />
        <Detail label="Phone" value={profile.phone} />
        <Detail label="Staff ID" value={profile.staff_id} />
      </Section>
      <Section title="Academic details">
        <Detail label="Department" value={profile.department} />
        <Detail label="Faculty" value={profile.faculty_name} />
      </Section>
      <Section title="Login account">
        <Detail label="Login email" value={profile.login_email} />
        <Detail label="Account status" value={profile.account_status} />
        <Detail label="Account created" value={profile.account_created_at} />
      </Section>
      <View style={styles.note}>
        <Text style={styles.noteTitle}>Need to update your details?</Text>
        <Text style={styles.meta}>Name, phone, department, and other profile details are managed by an administrator. You can change your password at any time.</Text>
        <Pressable accessibilityRole="button" onPress={() => router.push('/change-password')} style={styles.passwordButton}><Text style={styles.passwordText}>Change password</Text></Pressable>
      </View>
    </> : null}
  </ScrollView></SafeAreaView>;
}

function Stat({ label, value }: { label: string; value: number }) {
  return <View style={styles.stat}><Text style={styles.statValue}>{value}</Text><Text style={styles.statLabel}>{label}</Text></View>;
}
function Section({ title, children }: { title: string; children: ReactNode }) {
  return <View style={styles.section}><Text style={styles.sectionTitle}>{title}</Text>{children}</View>;
}
function Detail({ label, value }: { label: string; value: string | null }) {
  return <View style={styles.detail}><Text style={styles.detailLabel}>{label}</Text><Text selectable style={styles.detailValue}>{value || '—'}</Text></View>;
}
const styles = StyleSheet.create({
  safe: { backgroundColor: colors.paper, flex: 1 }, content: { padding: 18, paddingBottom: 36 },
  back: { color: colors.accent, fontSize: 13, fontWeight: '700', marginBottom: 18 },
  kicker: { color: colors.accent, fontSize: 10, fontWeight: '800', letterSpacing: 1.2 },
  title: { color: colors.ink, fontSize: 24, fontWeight: '800', marginTop: 6 },
  identity: { alignItems: 'center', backgroundColor: colors.white, borderColor: colors.line, borderRadius: 9, borderWidth: 1, flexDirection: 'row', marginTop: 14, padding: 13 },
  avatar: { alignItems: 'center', backgroundColor: '#F3E7D5', borderRadius: 23, height: 46, justifyContent: 'center', width: 46 },
  avatarImage: { borderRadius: 23, height: 46, width: 46 },
  initial: { color: colors.accent, fontSize: 18, fontWeight: '800' },
  identityCopy: { flex: 1, marginLeft: 10 },
  name: { color: colors.ink, fontSize: 13, fontWeight: '800' },
  meta: { color: colors.muted, fontSize: 10, lineHeight: 15, marginTop: 4 },
  status: { fontSize: 9, fontWeight: '800', textTransform: 'capitalize' },
  active: { color: '#4B816A' }, inactive: { color: colors.danger },
  photoActions: { flexDirection: 'row', gap: 8, marginTop: 9 },
  photoButton: { backgroundColor: colors.accent, borderRadius: 6, paddingHorizontal: 12, paddingVertical: 9 },
  photoButtonText: { color: colors.white, fontSize: 10, fontWeight: '800' },
  removeButton: { backgroundColor: colors.white, borderColor: colors.line, borderWidth: 1 },
  removeButtonText: { color: colors.danger, fontSize: 10, fontWeight: '800' },
  success: { color: '#4B816A', fontSize: 11, marginTop: 8 },
  stats: { flexDirection: 'row', gap: 7, marginTop: 10 },
  stat: { alignItems: 'center', backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, flex: 1, padding: 10 },
  statValue: { color: colors.ink, fontSize: 18, fontWeight: '800' },
  statLabel: { color: colors.muted, fontSize: 8, marginTop: 4, textAlign: 'center' },
  section: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 9, borderWidth: 1, marginTop: 11, padding: 13 },
  sectionTitle: { color: colors.ink, fontSize: 13, fontWeight: '800', marginBottom: 5 },
  detail: { borderTopColor: colors.line, borderTopWidth: 1, paddingVertical: 8 },
  detailLabel: { color: colors.muted, fontSize: 9, fontWeight: '600' },
  detailValue: { color: colors.ink, fontSize: 11, marginTop: 3 },
  note: { backgroundColor: '#F3E7D5', borderRadius: 9, marginTop: 12, padding: 14 },
  noteTitle: { color: colors.ink, fontSize: 12, fontWeight: '800' },
  passwordButton: { alignSelf: 'flex-start', backgroundColor: colors.accent, borderRadius: 6, marginTop: 11, paddingHorizontal: 11, paddingVertical: 9 },
  passwordText: { color: colors.white, fontSize: 10, fontWeight: '800' },
  error: { color: colors.danger, fontSize: 12, marginTop: 12 },
});
