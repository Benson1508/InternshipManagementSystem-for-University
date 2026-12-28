import { useEffect, useState } from 'react';
import * as DocumentPicker from 'expo-document-picker';
import { Image, KeyboardAvoidingView, Platform, Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { router } from 'expo-router';
import { getStudentProfile, getUploadedAssetUrl, removeStudentProfilePhoto, updateStudentProfile, uploadStudentProfilePhoto, uploadStudentResume } from '../lib/api';
import { isValidEmail, isValidPhone, normalizePhone } from '../lib/validation';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#C4884B', line: '#E3E9F0', danger: '#D08770' };
type Faculty = { faculty_id: number; faculty_name: string };
type Profile = Record<string, string | number | null>;

export default function StudentProfileScreen() {
  const [profile, setProfile] = useState<Profile>({});
  const [faculties, setFaculties] = useState<Faculty[]>([]);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');
  const [loading, setLoading] = useState(false);
  const [resumeBusy, setResumeBusy] = useState(false);
  const [photoBusy, setPhotoBusy] = useState(false);
  useEffect(() => { getStudentProfile().then((response) => { setProfile(response.profile); setFaculties(response.faculties); }).catch((e) => setError(e instanceof Error ? e.message : 'Unable to load profile.')); }, []);
  const set = (field: string, value: string | number) => setProfile((current) => ({ ...current, [field]: value }));
  const save = async () => {
    setError(''); setMessage('');
    if (!isValidEmail(String(profile.email || ''))) { setError('Enter a valid email address.'); return; }
    if (!isValidPhone(String(profile.phone || ''))) { setError('Phone number must be exactly 10 digits.'); return; }
    setLoading(true);
    try { const response = await updateStudentProfile({ full_name: String(profile.full_name || ''), email: String(profile.email || '').trim(), phone: String(profile.phone || ''), course: String(profile.course || ''), faculty_id: Number(profile.faculty_id || 0), emergency_contact_name: String(profile.emergency_contact_name || ''), emergency_contact_phone: String(profile.emergency_contact_phone || ''), skills: String(profile.skills || ''), interests: String(profile.interests || '') }); setMessage(response.message); }
    catch (e) { setError(e instanceof Error ? e.message : 'Unable to update profile.'); }
    finally { setLoading(false); }
  };
  const pickResume = async () => {
    const result = await DocumentPicker.getDocumentAsync({ type: ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'], copyToCacheDirectory: true });
    if (result.canceled || !result.assets[0]) return;
    setResumeBusy(true); setError(''); setMessage('');
    try { const asset = result.assets[0]; const response = await uploadStudentResume({ uri: asset.uri, name: asset.name, type: asset.mimeType || 'application/octet-stream' }); setProfile((current) => ({ ...current, resume_path: response.resume_path })); setMessage(response.message); }
    catch (e) { setError(e instanceof Error ? e.message : 'Unable to upload resume.'); }
    finally { setResumeBusy(false); }
  };
  const pickProfilePhoto = async () => {
    const result = await DocumentPicker.getDocumentAsync({ type: ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], copyToCacheDirectory: true });
    if (result.canceled || !result.assets[0]) return;
    setPhotoBusy(true); setError(''); setMessage('');
    try {
      const asset = result.assets[0];
      const response = await uploadStudentProfilePhoto({ uri: asset.uri, name: asset.name, type: asset.mimeType || 'image/jpeg' });
      setProfile((current) => ({ ...current, profile_photo: response.profile_photo }));
      setMessage(response.message);
    } catch (e) { setError(e instanceof Error ? e.message : 'Unable to upload profile photo.'); }
    finally { setPhotoBusy(false); }
  };
  const removeProfilePhoto = async () => {
    setPhotoBusy(true); setError(''); setMessage('');
    try {
      const response = await removeStudentProfilePhoto();
      setProfile((current) => ({ ...current, profile_photo: null }));
      setMessage(response.message);
    } catch (e) { setError(e instanceof Error ? e.message : 'Unable to remove profile photo.'); }
    finally { setPhotoBusy(false); }
  };
  return <SafeAreaView style={styles.safe}><KeyboardAvoidingView style={styles.flex} behavior={Platform.OS === 'ios' ? 'padding' : 'height'}><ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled"><Pressable onPress={() => router.back()}><Text style={styles.back}>‹ Dashboard</Text></Pressable><Text style={styles.kicker}>STUDENT ACCOUNT</Text><Text style={styles.title}>My profile</Text>
    <View style={photoStyles.section}>
      {profile.profile_photo ? <Image source={{ uri: getUploadedAssetUrl('avatars', String(profile.profile_photo)) }} style={photoStyles.image} /> : <View style={photoStyles.placeholder}><Text style={photoStyles.initial}>{String(profile.full_name || 'S').charAt(0).toUpperCase()}</Text></View>}
      <View style={photoStyles.details}>
        <Text style={photoStyles.title}>Profile photo</Text>
        <Text style={photoStyles.hint}>JPG, PNG, GIF or WEBP. Maximum 5 MB.</Text>
        <View style={photoStyles.actions}>
          <Pressable disabled={photoBusy} onPress={pickProfilePhoto} style={photoStyles.button}><Text style={photoStyles.buttonText}>{photoBusy ? 'Working...' : profile.profile_photo ? 'Replace photo' : 'Upload photo'}</Text></Pressable>
          {profile.profile_photo ? <Pressable disabled={photoBusy} onPress={removeProfilePhoto} style={photoStyles.removeButton}><Text style={photoStyles.removeText}>Remove</Text></Pressable> : null}
        </View>
      </View>
    </View>
    <Text style={styles.label}>Student number</Text><Text style={styles.readOnly}>{String(profile.student_number || 'Loading...')}</Text>
    <Text style={styles.label}>Registration number</Text><Text style={styles.readOnly}>{String(profile.registration_number || '')}</Text>
    <Field label="Full name" value={String(profile.full_name || '')} onChangeText={(value) => set('full_name', value)} />
    <Field label="Email address" value={String(profile.email || '')} onChangeText={(value) => set('email', value)} keyboardType="email-address" />
    <Field label="Phone number" value={String(profile.phone || '')} onChangeText={(value) => set('phone', normalizePhone(value))} keyboardType="phone-pad" />
    <Field label="Course" value={String(profile.course || '')} onChangeText={(value) => set('course', value)} />
    <Field label="Emergency contact name" value={String(profile.emergency_contact_name || '')} onChangeText={(value) => set('emergency_contact_name', value)} />
    <Field label="Emergency contact phone" value={String(profile.emergency_contact_phone || '')} onChangeText={(value) => set('emergency_contact_phone', normalizePhone(value))} keyboardType="phone-pad" />
    <Field label="Skills" value={String(profile.skills || '')} onChangeText={(value) => set('skills', value)} />
    <Field label="Interests" value={String(profile.interests || '')} onChangeText={(value) => set('interests', value)} />
    <Text style={styles.label}>Faculty</Text><View style={styles.faculties}>{faculties.map((faculty) => <Pressable key={faculty.faculty_id} onPress={() => set('faculty_id', faculty.faculty_id)} style={[styles.faculty, Number(profile.faculty_id) === faculty.faculty_id && styles.selected]}><Text style={styles.facultyText}>{faculty.faculty_name}</Text></Pressable>)}</View>
    <Pressable disabled={resumeBusy} onPress={pickResume} style={styles.resumeButton}><Text style={styles.resumeButtonText}>{resumeBusy ? 'Uploading resume...' : profile.resume_path ? 'Replace resume' : 'Upload resume'}</Text></Pressable>
    {profile.resume_path ? <Text style={styles.resume}>Resume on file: {String(profile.resume_path)}</Text> : null}
    {error ? <Text style={styles.error}>{error}</Text> : null}{message ? <Text style={styles.message}>{message}</Text> : null}
    <Pressable disabled={loading} onPress={save} style={styles.save}><Text style={styles.saveText}>{loading ? 'Saving...' : 'Save profile'}</Text></Pressable>
  </ScrollView></KeyboardAvoidingView></SafeAreaView>;
}
function Field({ label, value, onChangeText, keyboardType }: { label: string; value: string; onChangeText: (value: string) => void; keyboardType?: 'default' | 'email-address' | 'phone-pad' }) { return <View><Text style={styles.label}>{label}</Text><TextInput value={value} onChangeText={onChangeText} keyboardType={keyboardType} maxLength={keyboardType === 'phone-pad' ? 10 : keyboardType === 'email-address' ? 254 : undefined} autoCapitalize="none" style={styles.input}/></View>; }
const styles = StyleSheet.create({ safe: { backgroundColor: colors.paper, flex: 1 }, flex: { flex: 1 }, content: { padding: 20, paddingBottom: 40 }, back: { color: colors.accent, fontSize: 13, fontWeight: '700', marginBottom: 20 }, kicker: { color: colors.accent, fontSize: 10, fontWeight: '800', letterSpacing: 1.3 }, title: { color: colors.ink, fontSize: 25, fontWeight: '800', marginTop: 6 }, label: { color: colors.ink, fontSize: 12, fontWeight: '700', marginBottom: 6, marginTop: 17 }, readOnly: { backgroundColor: '#EEF1F4', borderRadius: 7, color: colors.muted, padding: 12 }, input: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, color: colors.ink, padding: 12 }, faculties: { gap: 6 }, faculty: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, padding: 11 }, selected: { backgroundColor: '#F3E7D5', borderColor: colors.accent }, facultyText: { color: colors.ink, fontSize: 12 }, resumeButton: { alignItems: 'center', backgroundColor: '#F3E7D5', borderColor: colors.accent, borderRadius: 7, borderWidth: 1, marginTop: 16, padding: 12 }, resumeButtonText: { color: colors.accent, fontSize: 12, fontWeight: '800' }, resume: { color: colors.muted, fontSize: 11, marginTop: 8 }, error: { color: colors.danger, fontSize: 12, marginTop: 14 }, message: { color: '#4B816A', fontSize: 12, marginTop: 14 }, save: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 7, marginTop: 22, padding: 14 }, saveText: { color: colors.white, fontWeight: '800' } });
const photoStyles = StyleSheet.create({ section: { alignItems: 'center', backgroundColor: colors.white, borderColor: colors.line, borderRadius: 10, borderWidth: 1, flexDirection: 'row', gap: 14, marginTop: 20, padding: 14 }, image: { borderRadius: 38, height: 76, width: 76 }, placeholder: { alignItems: 'center', backgroundColor: '#F3E7D5', borderRadius: 38, height: 76, justifyContent: 'center', width: 76 }, initial: { color: colors.accent, fontSize: 28, fontWeight: '800' }, details: { flex: 1 }, title: { color: colors.ink, fontSize: 14, fontWeight: '800' }, hint: { color: colors.muted, fontSize: 10, marginTop: 4 }, actions: { flexDirection: 'row', flexWrap: 'wrap', gap: 7, marginTop: 9 }, button: { backgroundColor: '#F3E7D5', borderRadius: 6, paddingHorizontal: 10, paddingVertical: 8 }, buttonText: { color: colors.accent, fontSize: 11, fontWeight: '800' }, removeButton: { backgroundColor: '#FBECE8', borderRadius: 6, paddingHorizontal: 10, paddingVertical: 8 }, removeText: { color: colors.danger, fontSize: 11, fontWeight: '800' } });
