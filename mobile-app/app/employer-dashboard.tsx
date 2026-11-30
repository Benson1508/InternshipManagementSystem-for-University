import { useEffect, useState } from 'react';
import { Pressable, SafeAreaView, ScrollView, StyleSheet, Text, View } from 'react-native';
import { router } from 'expo-router';
import { getEmployerDashboard, logout } from '../lib/api';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#4F9A94', accentLight: '#DDEFEA', line: '#E3E9F0', warning: '#E4B75B', danger: '#D08770' };
type Row = Record<string, string | number>;
const employerTasks = [
  { title: 'Applications', detail: 'Review applicants and decisions', route: '/employer-applications' },
  { title: 'Opportunities', detail: 'Post and manage internship positions', route: '/employer-opportunities' },
  { title: 'My students', detail: 'View assigned students and placements', route: '/employer-students' },
  { title: 'Submit evaluation', detail: 'Rate an active internship', route: '/employer-evaluate' },
  { title: 'Evaluation history', detail: 'Track submitted evaluations', route: '/employer-evaluation-history' },
] as const;
const shortcutStyles = StyleSheet.create({
  quickGrid: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  quickAction: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, justifyContent: 'center', minHeight: 72, padding: 11, width: '48%' },
  quickPressed: { opacity: 0.78 },
  quickTitle: { color: colors.ink, fontSize: 11, fontWeight: '800' },
  quickDetail: { color: colors.muted, fontSize: 9, lineHeight: 13, marginTop: 4 },
});
const logoutStyles = StyleSheet.create({
  footer: { borderTopColor: colors.line, borderTopWidth: 1, marginTop: 26, paddingTop: 16 },
  button: { alignItems: 'center', alignSelf: 'stretch', backgroundColor: '#F1F7F6', borderColor: '#C9E0DC', borderRadius: 7, borderWidth: 1, justifyContent: 'center', minHeight: 44, paddingHorizontal: 12 },
  text: { color: colors.accent, fontSize: 11, fontWeight: '800' },
});

export default function EmployerDashboardScreen() {
  const [company, setCompany] = useState('Employer workspace');
  const [contact, setContact] = useState('');
  const [stats, setStats] = useState<Record<string, number>>({});
  const [applications, setApplications] = useState<Row[]>([]);
  const [students, setStudents] = useState<Row[]>([]);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    getEmployerDashboard().then((data) => {
      setCompany(data.employer.company_name || 'Employer workspace');
      setContact(data.employer.contact_name || data.employer.email || '');
      setStats(data.stats);
      setApplications(data.pending_applications);
      setStudents(data.students);
    }).catch((requestError) => setError(requestError instanceof Error ? requestError.message : 'Unable to load employer dashboard.')).finally(() => setLoading(false));
  }, []);

  const cards = [
    ['Students', stats.total_students],
    ['Active internships', stats.active_students],
    ['Completed', stats.completed_internships],
    ['Pending applications', stats.pending_applications],
    ['Evaluations submitted', stats.evaluations_submitted],
  ];
  const signOut = async () => {
    try { await logout(); } catch (logoutError) { setError(logoutError instanceof Error ? logoutError.message : 'Signed out locally.'); }
    router.replace('/');
  };

  return <SafeAreaView style={styles.safe}>
    <ScrollView contentContainerStyle={styles.content}>
      <Text style={styles.kicker}>EMPLOYER DASHBOARD</Text>
      <Text style={styles.title}>Welcome back, {contact}</Text>
      <Text style={styles.company}>{company}</Text>
      {error ? <Text style={styles.error}>{error}</Text> : null}
      {loading ? <Text style={styles.empty}>Loading your employer records...</Text> : null}

      <View style={styles.statsGrid}>{cards.map(([label, value]) => <View key={label} style={[styles.statCard, label === 'Pending applications' && Number(value) > 0 ? styles.attention : null]}><Text style={styles.statValue}>{value ?? 0}</Text><Text style={styles.statLabel}>{label}</Text></View>)}</View>

      <View style={styles.sectionHead}><Text style={styles.sectionTitle}>Work areas</Text></View>
      <View style={shortcutStyles.quickGrid}>{employerTasks.map((task) => <Pressable accessibilityRole="button" key={task.route} onPress={() => router.push(task.route)} style={({ pressed }) => [shortcutStyles.quickAction, pressed && shortcutStyles.quickPressed]}><Text style={shortcutStyles.quickTitle}>{task.title}</Text><Text style={shortcutStyles.quickDetail}>{task.detail}</Text></Pressable>)}</View>

      <View style={styles.sectionHead}><Text style={styles.sectionTitle}>New applications</Text><Text style={styles.count}>{applications.length}</Text></View>
      {applications.length === 0 && !loading ? <Text style={styles.empty}>No applications are awaiting review.</Text> : null}
      {applications.map((application) => <Pressable accessibilityRole="button" key={String(application.application_id)} onPress={() => router.push({ pathname: '/employer-application', params: { id: String(application.application_id) } })} style={styles.item}><View style={styles.applicationMark}><Text style={styles.markText}>{String(application.student_name || '?').slice(0, 1)}</Text></View><View style={styles.itemCopy}><Text style={styles.itemTitle}>{String(application.student_name)}</Text><Text style={styles.itemDetail}>{String(application.student_number)} · {String(application.course)}</Text><Text style={styles.itemDetail}>Applied for {String(application.opportunity_title)}</Text><Text style={styles.date}>{String(application.submitted_at)}</Text></View></Pressable>)}

      <View style={styles.sectionHead}><Text style={styles.sectionTitle}>My students</Text><Text style={styles.count}>{students.length}</Text></View>
      {students.length === 0 && !loading ? <Text style={styles.empty}>No students are assigned to your company yet.</Text> : null}
      {students.map((student) => <View key={String(student.internship_id)} style={styles.studentItem}><View style={styles.studentHead}><Text style={styles.itemTitle}>{String(student.student_name)}</Text><Text style={styles.status}>{String(student.internship_status).replace('_', ' ')}</Text></View><Text style={styles.itemDetail}>{String(student.student_number)} · {String(student.course)}</Text><Text style={styles.itemDetail}>{String(student.internship_title)}</Text><Text style={styles.itemDetail}>{String(student.start_date)} to {String(student.end_date)}</Text></View>)}
      <View style={logoutStyles.footer}><Pressable accessibilityLabel="Log out" accessibilityRole="button" onPress={signOut} style={logoutStyles.button}><Text style={logoutStyles.text}>Log out</Text></Pressable></View>
    </ScrollView>
  </SafeAreaView>;
}

const styles = StyleSheet.create({ safe: { backgroundColor: colors.paper, flex: 1 }, topBar: { alignItems: 'center', backgroundColor: colors.white, borderBottomColor: colors.line, borderBottomWidth: 1, flexDirection: 'row', justifyContent: 'space-between', paddingHorizontal: 16, paddingVertical: 11 }, brandRow: { alignItems: 'center', flexDirection: 'row' }, brandMark: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 5, height: 30, justifyContent: 'center', width: 30 }, brandText: { color: colors.white, fontSize: 10, fontWeight: '800' }, brandName: { color: colors.ink, fontSize: 12, fontWeight: '700', marginLeft: 8 }, signOut: { padding: 6 }, signOutText: { color: colors.muted, fontSize: 10, fontWeight: '700' }, content: { padding: 17, paddingBottom: 35 }, kicker: { color: colors.accent, fontSize: 10, fontWeight: '800', letterSpacing: 1.2 }, title: { color: colors.ink, fontSize: 23, fontWeight: '800', marginTop: 7 }, company: { color: colors.muted, fontSize: 13, marginTop: 4 }, error: { color: colors.danger, fontSize: 12, lineHeight: 18, marginTop: 12 }, statsGrid: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 19 }, statCard: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, minHeight: 82, padding: 12, width: '48%' }, attention: { borderTopColor: colors.warning, borderTopWidth: 3 }, statValue: { color: colors.ink, fontSize: 22, fontWeight: '800' }, statLabel: { color: colors.muted, fontSize: 10, marginTop: 5 }, sectionHead: { alignItems: 'center', flexDirection: 'row', marginBottom: 8, marginTop: 23 }, sectionTitle: { color: colors.ink, flex: 1, fontSize: 16, fontWeight: '800' }, count: { backgroundColor: colors.accentLight, borderRadius: 12, color: colors.accent, fontSize: 10, fontWeight: '800', overflow: 'hidden', paddingHorizontal: 9, paddingVertical: 4 }, item: { alignItems: 'flex-start', backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, flexDirection: 'row', marginBottom: 8, padding: 12 }, applicationMark: { alignItems: 'center', backgroundColor: colors.accentLight, borderRadius: 18, height: 36, justifyContent: 'center', width: 36 }, markText: { color: colors.accent, fontSize: 14, fontWeight: '800' }, itemCopy: { flex: 1, marginLeft: 10 }, itemTitle: { color: colors.ink, fontSize: 12, fontWeight: '800', textTransform: 'capitalize' }, itemDetail: { color: colors.muted, fontSize: 10, lineHeight: 15, marginTop: 3 }, date: { color: colors.muted, fontSize: 9, marginTop: 5 }, studentItem: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginBottom: 8, padding: 12 }, studentHead: { alignItems: 'center', flexDirection: 'row', justifyContent: 'space-between' }, status: { color: colors.accent, fontSize: 10, fontWeight: '800', textTransform: 'capitalize' }, empty: { color: colors.muted, fontSize: 12, paddingVertical: 12 } });
