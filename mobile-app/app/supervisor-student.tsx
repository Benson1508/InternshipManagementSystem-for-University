import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState, type ReactNode } from 'react';
import { Linking, Pressable, SafeAreaView, ScrollView, StyleSheet, Text, View } from 'react-native';
import { getSupervisorStudent } from '../lib/api';

type Student = {
  internship_id: number;
  internship_title: string;
  internship_description: string | null;
  internship_start: string;
  internship_end: string;
  internship_location: string | null;
  academic_year: string | null;
  internship_status: string;
  workplace_supervisor_name: string | null;
  workplace_supervisor_email: string | null;
  student_name: string;
  student_number: string;
  registration_number: string | null;
  course: string | null;
  student_phone: string | null;
  student_email: string | null;
  resume_path: string | null;
  faculty_name: string | null;
  company_name: string;
  industry: string | null;
  contact_name: string | null;
  contact_email: string | null;
  contact_phone: string | null;
  company_website: string | null;
  company_address: string | null;
  assignment_status: string;
  assigned_at: string;
  assignment_notes: string | null;
  periods: Array<{ period_id: number; period_label: string; start_date: string; expected_end_date: string; status: 'pending' | 'done' | 'inactive'; is_expired: boolean; has_started: boolean; completed_at: string | null; supervisor_comment: string | null }>;
  history: Array<{ action: string; note: string | null; created_at: string; actor_email: string | null }>;
};

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#C4884B', line: '#E3E9F0', danger: '#B42318', green: '#4B816A' };

export default function SupervisorStudentScreen() {
  const { internshipId } = useLocalSearchParams<{ internshipId?: string }>();
  const [student, setStudent] = useState<Student | null>(null);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    if (!internshipId || !Number.isFinite(Number(internshipId))) {
      setError('Invalid internship reference.');
      setLoading(false);
      return;
    }
    getSupervisorStudent(Number(internshipId))
      .then((response) => setStudent(response.student))
      .catch((requestError) => setError(requestError instanceof Error ? requestError.message : 'Unable to load student details.'))
      .finally(() => setLoading(false));
  }, [internshipId]);

  const openContact = (kind: 'mailto' | 'tel', value: string | null) => {
    if (value) Linking.openURL(`${kind}:${value}`).catch(() => setError('Could not open the contact app.'));
  };

  return <SafeAreaView style={styles.safe}><ScrollView contentContainerStyle={styles.content}>
    <Pressable onPress={() => router.back()}><Text style={styles.back}>‹ My students</Text></Pressable>
    {loading ? <Text style={styles.empty}>Loading student details...</Text> : null}
    {error ? <Text accessibilityRole="alert" style={styles.error}>{error}</Text> : null}
    {student ? <>
      <Text style={styles.kicker}>ASSIGNED STUDENT</Text>
      <Text style={styles.title}>{student.student_name}</Text>
      <Text style={styles.subtitle}>{student.student_number}{student.course ? ` · ${student.course}` : ''}{student.faculty_name ? ` · ${student.faculty_name}` : ''}</Text>
      <View style={styles.statusRow}><Text style={styles.statusLabel}>Assignment</Text><Text style={styles.status}>{student.assignment_status.replace('_', ' ')}</Text></View>

      <Section title="Student">
        <Detail label="Student number" value={student.student_number} />
        <Detail label="Registration number" value={student.registration_number} />
        <Detail label="Course" value={student.course} />
        <Detail label="Faculty" value={student.faculty_name} />
        <Detail label="Email" value={student.student_email} />
        <Detail label="Phone" value={student.student_phone} />
        {student.student_email ? <Action label="Email student" onPress={() => openContact('mailto', student.student_email)} /> : null}
        {student.student_phone ? <Action label="Call student" onPress={() => openContact('tel', student.student_phone)} /> : null}
        {student.resume_path ? <Detail label="Resume on file" value={student.resume_path} /> : null}
      </Section>

      <Section title="Internship">
        <Detail label="Title" value={student.internship_title} />
        <Detail label="Status" value={student.internship_status.replace('_', ' ')} />
        <Detail label="Dates" value={`${student.internship_start} to ${student.internship_end}`} />
        <Detail label="Academic year" value={student.academic_year} />
        <Detail label="Location" value={student.internship_location} />
        <Detail label="Workplace supervisor" value={student.workplace_supervisor_name} />
        <Detail label="Workplace supervisor email" value={student.workplace_supervisor_email} />
        {student.internship_description ? <Text style={styles.description}>{student.internship_description}</Text> : null}
      </Section>

      <Section title="Company">
        <Detail label="Company" value={student.company_name} />
        <Detail label="Industry" value={student.industry} />
        <Detail label="Contact person" value={student.contact_name} />
        <Detail label="Contact email" value={student.contact_email} />
        <Detail label="Contact phone" value={student.contact_phone} />
        <Detail label="Website" value={student.company_website} />
        <Detail label="Address" value={student.company_address} />
      </Section>

      <Section title="Assignment">
        <Detail label="Assigned on" value={student.assigned_at} />
        <Detail label="Assignment notes" value={student.assignment_notes} />
      </Section>

      <Section title="University supervisor evaluations">
        {[1, 2].map((supervisionNumber) => <Action
          key={supervisionNumber}
          label={`${supervisionNumber === 1 ? 'First' : 'Second'} supervision evaluation`}
          onPress={() => router.push({
            pathname: '/supervisor-evaluate',
            params: { internshipId: String(student.internship_id), supervisionNumber: String(supervisionNumber) },
          })}
        />)}
      </Section>

      <Section title={`Supervision periods · ${student.periods.length}`}>
        {!student.periods.length ? <Text style={styles.emptySection}>No supervision periods have been set up.</Text> : null}
        {student.periods.map((period) => <View key={period.period_id} style={styles.period}>
          <View style={styles.periodHead}><Text style={styles.periodTitle}>{period.period_label}</Text><Text style={[styles.periodStatus, period.status === 'done' ? styles.done : period.is_expired ? styles.expired : styles.pending]}>{period.status === 'done' ? 'Confirmed' : period.status === 'inactive' ? 'Inactive — admin extension required' : period.is_expired ? 'Expired — admin extension required' : 'Pending'}</Text></View>
          <Text style={styles.meta}>{period.start_date} to {period.expected_end_date}</Text>
          {period.completed_at ? <Text style={styles.meta}>Confirmed {period.completed_at}</Text> : null}
          {period.supervisor_comment ? <Text style={styles.comment}>{period.supervisor_comment}</Text> : null}
          {period.status !== 'done' && (period.is_expired || !period.has_started) ? <Text style={styles.expiredHint}>{period.status === 'inactive' ? 'Only an administrator can extend this supervision period.' : period.is_expired ? 'The confirmation period has ended. Contact an administrator for an extension.' : `Confirmation will be available on or after ${period.start_date}.`}</Text> : <Pressable accessibilityRole="button" disabled={period.is_expired} onPress={() => router.push({ pathname: '/supervisor-confirm', params: { periodId: String(period.period_id) } })} style={[styles.periodAction, period.is_expired && styles.disabled]}><Text style={styles.actionText}>{period.status === 'done' ? 'View / reopen' : 'Confirm supervision'}</Text></Pressable>}
        </View>)}
      </Section>

      {student.history.length ? <Section title="Supervision history">
        {student.history.map((item, index) => <View key={`${item.action}-${item.created_at}-${index}`} style={styles.history}>
          <Text style={styles.historyAction}>{item.action.replace('_', ' ')}</Text>
          <Text style={styles.meta}>{item.created_at}{item.actor_email ? ` · ${item.actor_email}` : ''}</Text>
          {item.note ? <Text style={styles.comment}>{item.note}</Text> : null}
        </View>)}
      </Section> : null}
    </> : null}
  </ScrollView></SafeAreaView>;
}

function Section({ title, children }: { title: string; children: ReactNode }) {
  return <View style={styles.section}><Text style={styles.sectionTitle}>{title}</Text>{children}</View>;
}
function Detail({ label, value }: { label: string; value: string | null | undefined }) {
  if (!value) return null;
  return <View style={styles.detail}><Text style={styles.detailLabel}>{label}</Text><Text selectable style={styles.detailValue}>{value}</Text></View>;
}
function Action({ label, onPress }: { label: string; onPress: () => void }) {
  return <Pressable accessibilityRole="link" onPress={onPress} style={styles.contact}><Text style={styles.actionText}>{label}</Text></Pressable>;
}

const styles = StyleSheet.create({
  safe: { backgroundColor: colors.paper, flex: 1 }, content: { padding: 18, paddingBottom: 38 },
  back: { color: colors.accent, fontSize: 13, fontWeight: '700', marginBottom: 18 },
  kicker: { color: colors.accent, fontSize: 10, fontWeight: '800', letterSpacing: 1.2 },
  title: { color: colors.ink, fontSize: 24, fontWeight: '800', marginTop: 6 },
  subtitle: { color: colors.muted, fontSize: 11, marginTop: 5 },
  statusRow: { alignItems: 'center', flexDirection: 'row', justifyContent: 'space-between', marginTop: 12 },
  statusLabel: { color: colors.muted, fontSize: 11 }, status: { color: colors.green, fontSize: 11, fontWeight: '800' },
  section: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 9, borderWidth: 1, marginTop: 12, padding: 14 },
  sectionTitle: { color: colors.ink, fontSize: 14, fontWeight: '800', marginBottom: 8 },
  detail: { borderTopColor: colors.line, borderTopWidth: 1, paddingVertical: 8 },
  detailLabel: { color: colors.muted, fontSize: 10, fontWeight: '600' },
  detailValue: { color: colors.ink, fontSize: 12, marginTop: 3 },
  contact: { alignSelf: 'flex-start', backgroundColor: '#F3E7D5', borderRadius: 6, marginTop: 7, paddingHorizontal: 10, paddingVertical: 8 },
  actionText: { color: colors.accent, fontSize: 10, fontWeight: '800' },
  description: { color: colors.muted, fontSize: 11, lineHeight: 17, marginTop: 8 },
  empty: { color: colors.muted, fontSize: 12, marginTop: 12 },
  emptySection: { color: colors.muted, fontSize: 11 },
  error: { color: colors.danger, fontSize: 12 },
  period: { borderTopColor: colors.line, borderTopWidth: 1, paddingVertical: 10 },
  periodHead: { alignItems: 'center', flexDirection: 'row', justifyContent: 'space-between' },
  periodTitle: { color: colors.ink, flex: 1, fontSize: 12, fontWeight: '700' },
  periodStatus: { fontSize: 10, fontWeight: '800' },
  done: { color: colors.green }, pending: { color: colors.accent },
  meta: { color: colors.muted, fontSize: 10, marginTop: 5 },
  comment: { color: colors.muted, fontSize: 11, fontStyle: 'italic', lineHeight: 16, marginTop: 8 },
  periodAction: { alignSelf: 'flex-start', borderColor: colors.accent, borderRadius: 6, borderWidth: 1, marginTop: 9, paddingHorizontal: 10, paddingVertical: 7 },
  history: { borderTopColor: colors.line, borderTopWidth: 1, paddingVertical: 9 },
  historyAction: { color: colors.ink, fontSize: 11, fontWeight: '700', textTransform: 'capitalize' },
  expired: { color: colors.danger },
  expiredHint: { color: colors.danger, fontSize: 10, marginTop: 9 },
  disabled: { opacity: 0.5 },
});
