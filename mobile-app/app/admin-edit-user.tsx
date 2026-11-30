import { useEffect, useState } from 'react';
import { router, useLocalSearchParams } from 'expo-router';
import { KeyboardAvoidingView, Platform, Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { getAdminManageOptions, getAdminUser, performAdminModuleAction } from '../lib/api';
import { isValidEmail, isValidPhone, normalizePhone } from '../lib/validation';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#3E6291', light: '#E4ECF7', line: '#E3E9F0', danger: '#D08770', success: '#4B816A' };
type User = Record<string, string | number | boolean | null>;
type Faculty = { faculty_id: number; faculty_name: string };

export default function AdminEditUserScreen() {
  const { id } = useLocalSearchParams<{ id?: string }>();
  const userId = Number(id || 0);
  const [user, setUser] = useState<User | null>(null);
  const [faculties, setFaculties] = useState<Faculty[]>([]);
  const [courses, setCourses] = useState<string[]>([]);
  const [facultyId, setFacultyId] = useState(0);
  const [otherFacultyName, setOtherFacultyName] = useState('');
  const [canManageFaculties, setCanManageFaculties] = useState(false);
  const [facultyOptionsOpen, setFacultyOptionsOpen] = useState(false);
  const [courseOptionsOpen, setCourseOptionsOpen] = useState(false);
  const [courseIsOther, setCourseIsOther] = useState(false);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');

  useEffect(() => {
    if (!userId) {
      setError('A valid user was not selected.');
      setLoading(false);
      return;
    }
    Promise.all([getAdminUser(userId), getAdminManageOptions()])
      .then(([record, options]) => {
        if (!record) setError('User was not found or is outside your admin scope.');
        else {
          setUser(record);
          setFacultyId(Number(record.student_faculty_id || record.faculty_id || 0));
        }
        setFaculties(options.faculties.map((faculty) => ({ faculty_id: Number(faculty.faculty_id), faculty_name: String(faculty.faculty_name) })));
        setCourses(options.courses.map((item) => item.course));
        setCanManageFaculties(options.permissions.can_manage_faculties);
      })
      .catch((requestError) => setError(requestError instanceof Error ? requestError.message : 'Unable to load user.'))
      .finally(() => setLoading(false));
  }, [userId]);

  const set = (field: string, value: string) => setUser((current) => current ? { ...current, [field]: value } : current);

  const save = async () => {
    if (!user) return;
    if (!isValidEmail(String(user.email || ''))) {
      setError('Enter a valid email address.');
      return;
    }
    if (String(user.role) === 'student' && !isValidPhone(String(user.student_phone || ''))) {
      setError('Phone number must be exactly 10 digits.');
      return;
    }
    setSaving(true);
    setError('');
    setMessage('');
    try {
      await performAdminModuleAction('update_user', {
        id: userId,
        email: String(user.email || ''),
        full_name: String(user.student_name || ''),
        course: String(user.student_course || ''),
        phone: String(user.student_phone || ''),
        faculty_id: facultyId > 0 ? facultyId : 0,
        faculty_name: facultyId === -1 ? otherFacultyName.trim() : '',
        contact_name: String(user.contact_name || ''),
      });
      setMessage('User details saved.');
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Could not save user details.');
    } finally {
      setSaving(false);
    }
  };

  const role = String(user?.role || 'user');
  const currentCourse = String(user?.student_course || '');
  const courseOptions = Array.from(new Set([...courses, currentCourse].filter(Boolean)));
  return <SafeAreaView style={styles.safe}>
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : 'height'} style={styles.flex}>
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        <Pressable onPress={() => router.back()} style={styles.back}><Text style={styles.backText}>‹ Back to users</Text></Pressable>
        <Text style={styles.eyebrow}>ADMIN WORKSPACE · USERS</Text>
        <Text style={styles.title}>Edit user</Text>
        {loading ? <Text style={styles.meta}>Loading account details...</Text> : null}
        {user ? <View style={styles.form}>
          <View style={styles.accountHeading}><Text style={styles.accountEmail}>{String(user.email || '')}</Text><Text style={styles.accountRole}>{role}</Text></View>
          <Field label="Account email" value={String(user.email || '')} onChangeText={(value) => set('email', value)} keyboardType="email-address" />
          {role === 'student' ? <>
            <Text style={styles.label}>Student number</Text><Text style={styles.readOnly}>{String(user.student_number || '—')}</Text>
            <Field label="Full name" value={String(user.student_name || '')} onChangeText={(value) => set('student_name', value)} />
            <Field label="Phone" value={String(user.student_phone || '')} onChangeText={(value) => set('student_phone', normalizePhone(value))} keyboardType="phone-pad" />
            <Text style={styles.label}>Faculty</Text>
            <Pressable accessibilityRole="button" accessibilityState={{ expanded: facultyOptionsOpen }} onPress={() => setFacultyOptionsOpen((open) => !open)} style={styles.selector}>
              <Text style={[styles.selectorText, !facultyId && styles.selectorPlaceholder]}>{facultyId === -1 ? 'Other' : faculties.find((faculty) => faculty.faculty_id === facultyId)?.faculty_name || 'Select faculty'}</Text>
              <Text style={styles.selectorChevron}>{facultyOptionsOpen ? '⌃' : '⌄'}</Text>
            </Pressable>
            {facultyOptionsOpen ? <View style={styles.facultyList}>
              {faculties.map((faculty) => <Pressable key={faculty.faculty_id} onPress={() => setFacultyId(faculty.faculty_id)} style={[styles.facultyOption, facultyId === faculty.faculty_id && styles.facultySelected]}>
                <Text style={styles.facultyText}>{faculty.faculty_name}</Text>
              </Pressable>)}
              {canManageFaculties ? <Pressable onPress={() => setFacultyId(-1)} style={[styles.facultyOption, facultyId === -1 && styles.facultySelected]}>
                <Text style={styles.facultyText}>Other</Text>
              </Pressable> : null}
            </View> : null}
            {facultyId === -1 ? <Field label="New faculty name" value={otherFacultyName} onChangeText={setOtherFacultyName} /> : null}
            <Text style={styles.label}>Course</Text>
            <Pressable accessibilityRole="button" accessibilityState={{ expanded: courseOptionsOpen }} onPress={() => setCourseOptionsOpen((open) => !open)} style={styles.selector}>
              <Text style={[styles.selectorText, !courseIsOther && !currentCourse && styles.selectorPlaceholder]} numberOfLines={1}>{courseIsOther ? 'Other' : currentCourse || 'Select course'}</Text>
              <Text style={styles.selectorChevron}>{courseOptionsOpen ? '⌃' : '⌄'}</Text>
            </Pressable>
            {courseOptionsOpen ? <View style={styles.facultyList}>
              {courseOptions.map((course) => <Pressable key={course} onPress={() => { set('student_course', course); setCourseIsOther(false); setCourseOptionsOpen(false); }} style={[styles.facultyOption, !courseIsOther && currentCourse === course && styles.facultySelected]}><Text style={styles.facultyText}>{course}</Text></Pressable>)}
              <Pressable onPress={() => { set('student_course', ''); setCourseIsOther(true); setCourseOptionsOpen(false); }} style={[styles.facultyOption, courseIsOther && styles.facultySelected]}><Text style={styles.facultyText}>Other</Text></Pressable>
            </View> : null}
            {courseIsOther ? <Field label="Course name" value={currentCourse} onChangeText={(value) => set('student_course', value)} /> : null}
          </> : null}
          {role === 'employer' ? <Field label="Contact name" value={String(user.contact_name || '')} onChangeText={(value) => set('contact_name', value)} /> : null}
          {message ? <Text style={styles.success}>{message}</Text> : null}
          {error ? <Text accessibilityRole="alert" style={styles.error}>{error}</Text> : null}
          <Pressable disabled={saving} onPress={save} style={({ pressed }) => [styles.save, pressed && styles.pressed, saving && styles.disabled]}>
            <Text style={styles.saveText}>{saving ? 'Saving...' : 'Save user details'}</Text>
          </Pressable>
        </View> : null}
        {!loading && !user && error ? <Text accessibilityRole="alert" style={styles.error}>{error}</Text> : null}
      </ScrollView>
    </KeyboardAvoidingView>
  </SafeAreaView>;
}

function Field({ label, value, onChangeText, keyboardType }: { label: string; value: string; onChangeText: (value: string) => void; keyboardType?: 'default' | 'email-address' | 'phone-pad' }) {
  return <View><Text style={styles.label}>{label}</Text><TextInput autoCapitalize="none" keyboardType={keyboardType} maxLength={keyboardType === 'phone-pad' ? 10 : keyboardType === 'email-address' ? 254 : undefined} onChangeText={onChangeText} style={styles.input} value={value}/></View>;
}

const styles = StyleSheet.create({
  safe: { backgroundColor: colors.paper, flex: 1 },
  flex: { flex: 1 },
  content: { padding: 20, paddingBottom: 40 },
  back: { alignSelf: 'flex-start', marginBottom: 20, paddingVertical: 6 },
  backText: { color: colors.accent, fontSize: 13, fontWeight: '700' },
  eyebrow: { color: colors.accent, fontSize: 10, fontWeight: '800', letterSpacing: 1.3 },
  title: { color: colors.ink, fontSize: 26, fontWeight: '800', marginTop: 6 },
  form: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginTop: 18, padding: 16 },
  accountHeading: { borderBottomColor: colors.line, borderBottomWidth: 1, marginBottom: 4, paddingBottom: 12 },
  accountEmail: { color: colors.ink, fontSize: 15, fontWeight: '800' },
  accountRole: { color: colors.muted, fontSize: 11, marginTop: 4, textTransform: 'capitalize' },
  label: { color: colors.ink, fontSize: 12, fontWeight: '700', marginBottom: 6, marginTop: 16 },
  input: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, color: colors.ink, paddingHorizontal: 12, paddingVertical: 11 },
  readOnly: { backgroundColor: '#EEF1F4', borderRadius: 7, color: colors.muted, padding: 12 },
  facultyList: { gap: 7, marginTop: 2 },
  selector: { alignItems: 'center', backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, flexDirection: 'row', justifyContent: 'space-between', minHeight: 46, paddingHorizontal: 12 },
  selectorText: { color: colors.ink, flex: 1, fontSize: 12 },
  selectorPlaceholder: { color: '#94A3B8' },
  selectorChevron: { color: colors.muted, fontSize: 18, marginLeft: 8 },
  facultyOption: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, padding: 12 },
  facultySelected: { backgroundColor: colors.light, borderColor: colors.accent },
  facultyText: { color: colors.ink, fontSize: 12 },
  save: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 7, marginTop: 22, padding: 13 },
  saveText: { color: colors.white, fontSize: 13, fontWeight: '800' },
  pressed: { backgroundColor: '#2A4A6F' },
  disabled: { opacity: 0.65 },
  error: { color: colors.danger, fontSize: 12, lineHeight: 17, marginTop: 14 },
  success: { color: colors.success, fontSize: 12, marginTop: 14 },
  meta: { color: colors.muted, fontSize: 12, marginTop: 12 },
});
