import { useEffect, useState } from 'react';
import { Alert, KeyboardAvoidingView, Platform, Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import DateTimePicker from '@react-native-community/datetimepicker';
import { router } from 'expo-router';
import { getAdminManageOptions, performAdminAction } from '../lib/api';
import { isValidEmail, isValidPhone, normalizePhone } from '../lib/validation';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#3E6291', light: '#E4ECF7', line: '#E3E9F0', danger: '#D08770' };
const academicYears = Array.from({ length: 10 }, (_, index) => `${2026 + index}/${2027 + index}`);
const defaultApplicationDeadline = () => {
  const date = new Date();
  date.setDate(date.getDate() + 25);
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
};
type Action = 'create_user' | 'create_supervisor' | 'create_faculty' | 'create_opportunity' | 'assign_internship' | 'bulk_assign' | 'review_placement';
type Option = Record<string, string | number>;
type Options = { faculties: Option[]; employers: Option[]; students: Option[]; opportunities: Option[]; placements: Option[]; eligible_student_count: number; permissions: { can_manage_faculties: boolean; can_create_employers: boolean; can_manage_supervisors: boolean; can_manage_opportunities: boolean } };
const emptyOptions: Options = { faculties: [], employers: [], students: [], opportunities: [], placements: [], eligible_student_count: 0, permissions: { can_manage_faculties: false, can_create_employers: false, can_manage_supervisors: false, can_manage_opportunities: false } };

export default function AdminManageScreen() {
  const [action, setAction] = useState<Action>('create_user');
  const [form, setForm] = useState<Record<string, string | number>>({ role: 'student' });
  const [options, setOptions] = useState<Options>(emptyOptions);
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(false);

  useEffect(() => { getAdminManageOptions().then(setOptions).catch((e) => setError(e instanceof Error ? e.message : 'Unable to load management options.')); }, []);
  const set = (field: string, value: string | number) => setForm((current) => ({ ...current, [field]: value }));
  const submit = async () => {
    setError(''); setMessage('');
    if (action === 'bulk_assign' && !Number(form.opportunity_id || 0)) {
      setError('Select an open opportunity.');
      return;
    }
    const requiredEmailFields = action === 'create_opportunity'
      ? ['supervisor_email', ...(form.employer_mode === 'new' ? ['contact_email'] : [])]
      : action === 'create_user' || action === 'create_supervisor' ? ['email'] : [];
    if (requiredEmailFields.some((field) => !String(form[field] || '').trim())) {
      setError('Email address is required.');
      return;
    }
    if (Object.entries(form).some(([field, value]) => field.endsWith('email') && String(value).trim() && !isValidEmail(String(value)))) {
      setError('Enter a valid email address.');
      return;
    }
    const phoneRequired = (action === 'create_user' && ['student', 'employer'].includes(String(form.role))) || (action === 'create_opportunity' && form.employer_mode === 'new');
    const requiredPhoneField = action === 'create_opportunity' ? 'contact_phone' : 'phone';
    if (phoneRequired && !String(form[requiredPhoneField] || '').trim()) {
      setError('Phone number is required.');
      return;
    }
    if (Object.entries(form).some(([field, value]) => (field === 'phone' || field.endsWith('_phone')) && String(value).trim() && !isValidPhone(String(value)))) {
      setError('Phone number must be exactly 10 digits.');
      return;
    }
    const save = async () => {
      setLoading(true);
      try { const response = await performAdminAction(action, form); setMessage(response.temporary_password ? `${response.message} Temporary password: ${response.temporary_password}` : response.message); }
      catch (e) { setError(e instanceof Error ? e.message : 'Action failed.'); }
      finally { setLoading(false); }
    };
    if (action === 'bulk_assign') {
      Alert.alert('Bulk enroll eligible students?', 'This will assign students to the selected internship up to its remaining capacity.', [
        { text: 'Cancel', style: 'cancel' },
        { text: 'Assign students', onPress: () => { void save(); } },
      ]);
      return;
    }
    await save();
  };

  const actions = (['create_user', ...(options.permissions.can_manage_supervisors ? ['create_supervisor'] : []), ...(options.permissions.can_manage_faculties ? ['create_faculty'] : []), ...(options.permissions.can_manage_opportunities ? ['create_opportunity'] : []), 'assign_internship', 'bulk_assign', 'review_placement'] as Action[]);
  const chooseAction = (item: Action) => {
    setAction(item);
    setForm(item === 'create_user' ? { role: 'student' } : item === 'create_opportunity' ? { employer_mode: 'existing', academic_year: academicYears[0], application_deadline: defaultApplicationDeadline(), slots_available: 1 } : {});
    setMessage(''); setError('');
  };

  return <SafeAreaView style={styles.safeArea}>
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : 'height'} style={styles.keyboardView}>
      <ScrollView contentContainerStyle={styles.content} keyboardDismissMode="on-drag" keyboardShouldPersistTaps="handled">
        <Pressable onPress={() => router.back()}><Text style={styles.back}>‹ Admin modules</Text></Pressable>
        <Text style={styles.kicker}>ADMIN MANAGEMENT</Text>
        <Text style={styles.title}>Create and assign</Text>
        <Text style={styles.subtitle}>Changes are written to the same database as the website.</Text>
        <Pressable accessibilityRole="button" onPress={() => router.push('/admin-students-import')} style={[styles.action, { marginTop: 14 }]}><Text style={styles.actionText}>Bulk upload students</Text></Pressable>
        {options.permissions.can_manage_supervisors ? <Pressable accessibilityRole="button" onPress={() => router.push('/admin-supervisors-import')} style={[styles.action, { marginTop: 8 }]}><Text style={styles.actionText}>Bulk upload lecturers / supervisors</Text></Pressable> : null}
        <View style={styles.actions}>{actions.map((item) => <Pressable key={item} onPress={() => chooseAction(item)} style={[styles.action, action === item && styles.selected]}><Text style={[styles.actionText, action === item && styles.selectedText]}>{label(item)}</Text></Pressable>)}</View>
        {renderForm(action, form, set, options)}
        {error ? <Text style={styles.error}>{error}</Text> : null}
        {message ? <Text style={styles.message}>{message}</Text> : null}
        <Pressable disabled={loading} onPress={submit} style={styles.submit}><Text style={styles.submitText}>{loading ? 'Saving...' : action === 'review_placement' ? 'Submit decision' : action === 'bulk_assign' ? 'Assign eligible students' : 'Save changes'}</Text></Pressable>
      </ScrollView>
    </KeyboardAvoidingView>
  </SafeAreaView>;
}

function label(action: Action) { return ({ create_user: 'Add user', create_supervisor: 'Add university supervisor', create_faculty: 'Add faculty', create_opportunity: 'Post opportunity', assign_internship: 'Assign internship', bulk_assign: 'Bulk enroll students', review_placement: 'Review placement' }[action]); }

function renderForm(action: Action, form: Record<string, string | number>, set: (field: string, value: string | number) => void, options: Options) {
  if (action === 'bulk_assign') return <>
    <Text style={styles.sectionHeading}>Bulk enroll eligible students</Text>
    <Text style={styles.subtitle}>{options.eligible_student_count} active student{options.eligible_student_count === 1 ? '' : 's'} currently have no pending or in-progress internship. Students are assigned in record order, up to the opportunity’s remaining slots.</Text>
    {options.opportunities.length ? <Choice label="Open opportunity" options={options.opportunities.map((item) => ({ label: `${item.title} · ${item.company_name || ''} · ${item.academic_year} · ${item.slots_available} slots`, value: Number(item.opportunity_id) }))} value={Number(form.opportunity_id || 0)} onChange={(value) => set('opportunity_id', Number(value))} /> : <Text style={styles.error}>No open opportunities have remaining capacity.</Text>}
  </>;
  if (action === 'create_faculty') return <Field label="Faculty name" field="faculty_name" form={form} set={set} />;
  if (action === 'create_supervisor') return <>
    <Field label="Title (optional)" field="title" form={form} set={set} /><Field label="Full name" field="full_name" form={form} set={set} /><Field label="Email" field="email" form={form} set={set} keyboardType="email-address" /><Field label="Phone (optional)" field="phone" form={form} set={set} keyboardType="phone-pad" /><Field label="Staff ID (optional)" field="staff_id" form={form} set={set} /><Field label="Department (optional)" field="department" form={form} set={set} />
    <Choice label="Faculty (optional)" options={options.faculties.map((item) => ({ label: String(item.faculty_name), value: Number(item.faculty_id) }))} value={Number(form.faculty_id || 0)} onChange={(value) => set('faculty_id', value)} allowEmpty />
  </>;
  if (action === 'create_user') {
    const role = String(form.role || 'student');
    const roles = ['student', ...(options.permissions.can_create_employers ? ['employer'] : [])];
    return <>
      <Choice label="Account type" options={roles.map((value) => ({ label: value[0].toUpperCase() + value.slice(1), value }))} value={role} onChange={(value) => set('role', String(value))} />
      <Field label="Account email" field="email" form={form} set={set} keyboardType="email-address" />
      {role === 'student' ? <>
        <Field label="Student number (10 digits)" field="student_number" form={form} set={set} keyboardType="number-pad" /><Field label="Registration number" field="registration_number" form={form} set={set} /><Field label="Full name" field="full_name" form={form} set={set} /><Field label="Course" field="course" form={form} set={set} /><Field label="Phone" field="phone" form={form} set={set} keyboardType="phone-pad" />
        <Choice label="Faculty" options={options.faculties.map((item) => ({ label: String(item.faculty_name), value: Number(item.faculty_id) }))} value={Number(form.faculty_id || 0)} onChange={(value) => set('faculty_id', Number(value))} />
      </> : null}
      {role === 'employer' ? <><Field label="Company name" field="company_name" form={form} set={set} /><Field label="Industry" field="industry" form={form} set={set} /><Field label="Contact name" field="contact_name" form={form} set={set} /><Field label="Contact phone" field="phone" form={form} set={set} keyboardType="phone-pad" /><Field label="Website (optional)" field="website" form={form} set={set} /><Field label="Address (optional)" field="address" form={form} set={set} /></> : null}
    </>;
  }
  if (action === 'create_opportunity') {
    const employerMode = String(form.employer_mode || 'existing');
    const employerChoices = [
      ...options.employers.map((item) => ({ label: String(item.company_name), value: Number(item.employer_id) })),
      ...(options.permissions.can_create_employers ? [{ label: 'New organization', value: 'new' }] : []),
    ];
    return <>
      <Choice label="Employer or organization" options={employerChoices} value={employerMode === 'new' ? 'new' : Number(form.employer_id || 0)} onChange={(value) => { set('employer_mode', value === 'new' ? 'new' : 'existing'); set('employer_id', value === 'new' ? 0 : Number(value)); }} />
      {employerMode === 'new' ? <>
        <Text style={styles.sectionHeading}>New organization details</Text>
        <Field label="Company or organization name" field="company_name" form={form} set={set} />
        <Field label="Industry" field="industry" form={form} set={set} />
        <Field label="Contact name" field="contact_name" form={form} set={set} />
        <Field label="Contact email" field="contact_email" form={form} set={set} keyboardType="email-address" />
        <Field label="Contact phone" field="contact_phone" form={form} set={set} keyboardType="phone-pad" />
        <Field label="Website (optional)" field="website" form={form} set={set} />
        <Field label="Address (optional)" field="address" form={form} set={set} />
      </> : null}
      <Text style={styles.sectionHeading}>Position details</Text>
      <Field label="Opportunity title" field="title" form={form} set={set} />
      <Field label="Description (at least 20 characters)" field="description" form={form} set={set} multiline />
      <Field label="Available slots (1-100)" field="slots_available" form={form} set={set} keyboardType="number-pad" />
      <Choice label="Academic year" options={academicYears.map((year) => ({ label: year, value: year }))} value={String(form.academic_year || academicYears[0])} onChange={(value) => set('academic_year', String(value))} />
      <DateField label="Application deadline" value={String(form.application_deadline || '')} onChange={(value) => set('application_deadline', value)} />
      <Field label="Company application link (optional)" field="application_url" form={form} set={set} keyboardType="url" />
      <Text style={styles.sectionHeading}>Placement details</Text>
      <DateField label="Start date" value={String(form.start_date || '')} onChange={(value) => set('start_date', value)} />
      <DateField label="End date" value={String(form.end_date || '')} onChange={(value) => set('end_date', value)} />
      <Field label="Location" field="location" form={form} set={set} />
      <Field label="Supervisor name" field="supervisor_name" form={form} set={set} />
      <Field label="Supervisor email" field="supervisor_email" form={form} set={set} keyboardType="email-address" />
    </>;
  }
  if (action === 'assign_internship') return <>
    <Choice label="Student" options={options.students.map((item) => ({ label: `${item.full_name} (${item.student_number})`, value: Number(item.student_id) }))} value={Number(form.student_id || 0)} onChange={(value) => set('student_id', Number(value))} />
    <Choice label="Employer" options={options.employers.map((item) => ({ label: String(item.company_name), value: Number(item.employer_id) }))} value={Number(form.employer_id || 0)} onChange={(value) => set('employer_id', Number(value))} />
    <Choice label="Open opportunity (optional)" options={options.opportunities.map((item) => ({ label: String(item.title), value: Number(item.opportunity_id) }))} value={Number(form.opportunity_id || 0)} onChange={(value) => set('opportunity_id', Number(value))} allowEmpty />
    <Field label="Internship title" field="title" form={form} set={set} /><Field label="Description" field="description" form={form} set={set} multiline /><Field label="Academic year" field="academic_year" form={form} set={set} /><DateField label="Start date" value={String(form.start_date || '')} onChange={(value) => set('start_date', value)} /><DateField label="End date" value={String(form.end_date || '')} onChange={(value) => set('end_date', value)} /><Field label="Location" field="location" form={form} set={set} /><Field label="Supervisor name" field="supervisor_name" form={form} set={set} /><Field label="Supervisor email" field="supervisor_email" form={form} set={set} keyboardType="email-address" />
  </>;
  return <>
    <Choice label="Pending placement" options={options.placements.filter((item) => item.status === 'pending').map((item) => ({ label: `${item.student_name} · ${item.student_number}`, value: Number(item.placement_id) }))} value={Number(form.placement_id || 0)} onChange={(value) => set('placement_id', Number(value))} />
    <Choice label="Decision" options={[{ label: 'Approve', value: 'approved' }, { label: 'Reject', value: 'rejected' }]} value={String(form.decision || 'approved')} onChange={(value) => set('decision', String(value))} />
    <Field label="Remarks (required for rejection)" field="remarks" form={form} set={set} multiline />
  </>;
}

function Field({ label, field, form, set, keyboardType, multiline = false }: { label: string; field: string; form: Record<string, string | number>; set: (field: string, value: string | number) => void; keyboardType?: 'default' | 'number-pad' | 'phone-pad' | 'email-address' | 'url'; multiline?: boolean }) {
  return <View><Text style={styles.label}>{label}</Text><TextInput value={String(form[field] ?? '')} onChangeText={(value) => set(field, keyboardType === 'number-pad' ? Number(value.replace(/\D/g, '') || 0) : keyboardType === 'phone-pad' ? normalizePhone(value) : value)} keyboardType={keyboardType} maxLength={keyboardType === 'phone-pad' ? 10 : keyboardType === 'email-address' ? 254 : undefined} autoCapitalize={keyboardType === 'email-address' || keyboardType === 'url' ? 'none' : undefined} multiline={multiline} textAlignVertical={multiline ? 'top' : 'auto'} style={[styles.input, multiline && styles.multiline]} placeholderTextColor="#94A3B8" /></View>;
}

function DateField({ label, value, onChange }: { label: string; value: string; onChange: (value: string) => void }) {
  const [open, setOpen] = useState(false);
  const selectedDate = value ? new Date(`${value}T12:00:00`) : new Date();
  const minimumDate = new Date();
  minimumDate.setHours(0, 0, 0, 0);
  const formatDate = (date: Date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;

  return <View>
    <Text style={styles.label}>{label}</Text>
    <Pressable accessibilityRole="button" onPress={() => setOpen(true)} style={styles.dateButton}>
      <Text style={[styles.dateText, !value && styles.datePlaceholder]}>{value || 'Choose date'}</Text>
      <Text style={styles.dateIcon}>▦</Text>
    </Pressable>
    {open ? <DateTimePicker
      value={selectedDate}
      mode="date"
      display={Platform.OS === 'ios' ? 'compact' : 'default'}
      minimumDate={minimumDate}
      onValueChange={(_, date) => {
        if (date) onChange(formatDate(date));
        setOpen(false);
      }}
      onDismiss={() => setOpen(false)}
    /> : null}
  </View>;
}

function Choice({ label, options, value, onChange, allowEmpty = false }: { label: string; options: Array<{ label: string; value: string | number }>; value: string | number; onChange: (value: string | number) => void; allowEmpty?: boolean }) {
  return <View><Text style={styles.label}>{label}</Text><ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.choiceRow}>{allowEmpty ? <Pressable onPress={() => onChange(0)} style={[styles.choice, Number(value) === 0 && styles.choiceActive]}><Text style={styles.choiceText}>None</Text></Pressable> : null}{options.map((item) => <Pressable key={String(item.value)} onPress={() => onChange(item.value)} style={[styles.choice, String(value) === String(item.value) && styles.choiceActive]}><Text style={[styles.choiceText, String(value) === String(item.value) && styles.choiceTextActive]}>{item.label}</Text></Pressable>)}</ScrollView></View>;
}

const styles = StyleSheet.create({ safeArea: { flex: 1, backgroundColor: colors.paper }, keyboardView: { flex: 1 }, content: { padding: 18, paddingBottom: 40 }, back: { color: colors.accent, fontSize: 13, fontWeight: '700', marginBottom: 15 }, kicker: { color: colors.accent, fontSize: 10, fontWeight: '800', letterSpacing: 1.4 }, title: { color: colors.ink, fontSize: 25, fontWeight: '800', marginTop: 6 }, subtitle: { color: colors.muted, fontSize: 12, lineHeight: 18, marginTop: 6 }, actions: { gap: 6, marginTop: 17 }, action: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, padding: 10 }, selected: { backgroundColor: colors.light, borderColor: colors.accent }, actionText: { color: colors.ink, fontSize: 12, fontWeight: '700' }, selectedText: { color: colors.accent }, label: { color: colors.ink, fontSize: 11, fontWeight: '700', marginBottom: 5, marginTop: 13 }, input: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, color: colors.ink, paddingHorizontal: 11, paddingVertical: 10 }, multiline: { minHeight: 75 }, sectionHeading: { color: colors.ink, fontSize: 13, fontWeight: '800', marginTop: 20 }, dateButton: { alignItems: 'center', backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, flexDirection: 'row', justifyContent: 'space-between', minHeight: 43, paddingHorizontal: 11 }, dateText: { color: colors.ink, fontSize: 12 }, datePlaceholder: { color: '#94A3B8' }, dateIcon: { color: colors.accent, fontSize: 17 }, choiceRow: { gap: 6 }, choice: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, justifyContent: 'center', paddingHorizontal: 10, paddingVertical: 9 }, choiceActive: { backgroundColor: colors.light, borderColor: colors.accent }, choiceText: { color: colors.muted, fontSize: 10, fontWeight: '700' }, choiceTextActive: { color: colors.accent }, error: { color: colors.danger, fontSize: 11, marginTop: 12 }, message: { backgroundColor: '#E5F2EB', color: '#4B816A', fontSize: 11, lineHeight: 16, marginTop: 12, padding: 9 }, submit: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 7, marginTop: 20, padding: 14 }, submitText: { color: colors.white, fontSize: 12, fontWeight: '800' } });
