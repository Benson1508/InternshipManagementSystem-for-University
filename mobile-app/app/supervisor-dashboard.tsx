import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { Image, Pressable, SafeAreaView, ScrollView, StyleSheet, Text, View } from 'react-native';
import { getSupervisorDashboard, getUploadedAssetUrl, logout, type SupervisorPeriod } from '../lib/api';

type Assignment = {
  assignment_id: number;
  internship_id: number;
  assignment_status: string;
  internship_title: string;
  start_date: string;
  end_date: string;
  internship_status: string;
  student_name: string;
  student_number: string;
  course: string;
  company_name: string;
  periods: SupervisorPeriod[];
};
type Supervisor = { full_name: string; title: string | null; email: string; department: string | null; faculty_name: string | null; profile_photo: string | null };
type AttendanceSummary = { available: boolean; present_today: number; absent_today: number; needs_review: number; average_attendance: number };

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#C4884B', line: '#E3E9F0', danger: '#B42318', warning: '#9A741D' };

export default function SupervisorDashboardScreen() {
  const [supervisor, setSupervisor] = useState<Supervisor | null>(null);
  const [assignments, setAssignments] = useState<Assignment[]>([]);
  const [stats, setStats] = useState({ active_assignments: 0, pending_periods: 0, done_periods: 0 });
  const [isFacultyAdmin, setIsFacultyAdmin] = useState(false);
  const [attendanceSummary, setAttendanceSummary] = useState<AttendanceSummary | null>(null);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);

  const load = useCallback(() => {
    setLoading(true);
    setError('');
    getSupervisorDashboard()
      .then((response) => {
        setSupervisor(response.supervisor);
        setAssignments(response.assignments);
        setStats(response.stats);
        setIsFacultyAdmin(response.is_faculty_admin);
        setAttendanceSummary(response.attendance_summary);
      })
      .catch((requestError) => {
        setError(requestError instanceof Error ? requestError.message : 'Unable to load supervisor records.');
      })
      .finally(() => setLoading(false));
  }, []);
  useFocusEffect(useCallback(() => { load(); }, [load]));

  const signOut = async () => {
    try {
      await logout();
      router.replace('/');
    } catch (logoutError) {
      setError(logoutError instanceof Error ? logoutError.message : 'Unable to sign out.');
    }
  };

  return <SafeAreaView style={styles.safe}>
    <ScrollView contentContainerStyle={styles.content}>
      <View style={styles.identity}>
        <View style={styles.identityCopy}>
          <Text style={styles.kicker}>UNIVERSITY SUPERVISOR</Text>
          <Text style={styles.title}>Welcome back{supervisor ? `, ${supervisor.title ? `${supervisor.title} ` : ''}${supervisor.full_name}` : ''}</Text>
        </View>
        <Pressable accessibilityRole="button" accessibilityLabel="Edit profile" onPress={() => router.push('/supervisor-profile')} style={styles.avatar}>
          {supervisor?.profile_photo
            ? <Image source={{ uri: getUploadedAssetUrl('avatars', supervisor.profile_photo) }} style={styles.avatarImage} />
            : <Text style={styles.avatarText}>{supervisor?.full_name.split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase() || 'S'}</Text>}
        </Pressable>
      </View>
      {supervisor?.department || supervisor?.faculty_name ? <Text style={styles.meta}>{[supervisor.department, supervisor.faculty_name].filter(Boolean).join(' · ')}</Text> : null}
      {supervisor?.email ? <Text style={styles.meta}>{supervisor.email}</Text> : null}

      <View style={styles.stats}>
        <Stat value={stats.active_assignments} label="Active assignments" />
        <Stat value={stats.pending_periods} label="Pending" />
        <Stat value={stats.done_periods} label="Confirmed" />
      </View>

      {isFacultyAdmin ? <View style={styles.attendancePanel}>
        <Text style={styles.sectionTitle}>Faculty attendance</Text>
        <Text style={styles.attendanceScope}>Summary for your faculty only.</Text>
        {attendanceSummary?.available ? <View style={styles.attendanceStats}>
          <AttendanceStat value={attendanceSummary.present_today} label="Present today" />
          <AttendanceStat value={attendanceSummary.absent_today} label="Absent today" />
          <AttendanceStat value={attendanceSummary.needs_review} label="Needs review" attention />
          <AttendanceStat value={`${Number(attendanceSummary.average_attendance).toFixed(1)}%`} label="Average attendance" />
        </View> : <Text style={styles.attendanceUnavailable}>Attendance summary is unavailable until the workflow migrations and faculty assignment are configured.</Text>}
      </View> : null}

      <View style={styles.quickLinks}>
        <QuickLink label="My students" onPress={() => router.push('/supervisor-students')} />
        <QuickLink label="Notifications" onPress={() => router.push('/supervisor-notifications')} />
        <QuickLink label="My profile" onPress={() => router.push('/supervisor-profile')} />
        <QuickLink label="Change password" onPress={() => router.push('/change-password')} />
      </View>

      <View style={styles.sectionHeading}>
        <Text style={styles.sectionTitle}>Assigned students</Text>
        <Pressable accessibilityRole="button" onPress={() => router.push('/supervisor-students')}><Text style={styles.viewAll}>View all</Text></Pressable>
      </View>
      {error ? <Text accessibilityRole="alert" style={styles.error}>{error}</Text> : null}
      {loading ? <Text style={styles.empty}>Loading your assignments...</Text> : null}
      {!loading && !error && assignments.length === 0 ? <Text style={styles.empty}>You don&apos;t have any students assigned at the moment.</Text> : null}
      {assignments.map((assignment) => {
        const pending = assignment.periods.filter((period) => period.status === 'pending' && !period.is_expired).length;
        const inactive = assignment.periods.filter((period) => period.status !== 'done' && (period.status === 'inactive' || period.is_expired)).length;
        return <View key={assignment.assignment_id} style={styles.card}>
          <Pressable accessibilityRole="button" onPress={() => router.push({ pathname: '/supervisor-student', params: { internshipId: String(assignment.internship_id) } })}>
            <Text style={styles.student}>{assignment.student_name}</Text>
            <Text style={styles.meta}>{assignment.student_number} · {assignment.course}</Text>
            <Text style={styles.internship}>{assignment.internship_title}</Text>
            <Text style={styles.meta}>{assignment.company_name} · {assignment.start_date} to {assignment.end_date}</Text>
          </Pressable>
          {assignment.periods.map((period) => <View key={period.period_id} style={styles.periodRow}>
            <View style={styles.periodCopy}>
              <Text style={styles.periodTitle}>{period.period_label}</Text>
              <Text style={styles.periodMeta}>{period.start_date} to {period.expected_end_date}</Text>
              {period.status === 'done' && period.supervisor_comment ? <Text style={styles.periodComment}>{period.supervisor_comment}</Text> : null}
            </View>
            <Pressable accessibilityRole="button" disabled={period.status !== 'done' && (period.is_expired || !period.has_started)} onPress={() => router.push({ pathname: '/supervisor-confirm', params: { periodId: String(period.period_id) } })} style={[styles.periodAction, period.status === 'done' && styles.periodActionDone, (period.is_expired || !period.has_started) && period.status !== 'done' && styles.periodActionExpired]}>
              <Text style={[styles.periodActionText, period.status === 'done' && styles.periodActionDoneText]}>{period.status === 'done' ? 'View / reopen' : period.status === 'inactive' ? 'Inactive — contact admin' : period.is_expired ? 'Period ended — contact admin' : !period.has_started ? 'Scheduled' : 'Confirm'}</Text>
            </Pressable>
          </View>)}
          {!assignment.periods.length ? <Text style={styles.emptySmall}>No supervision periods set up yet.</Text> : null}
          <Text style={styles.summary}>{pending || inactive ? [pending ? `${pending} pending supervision${pending === 1 ? '' : 's'}` : '', inactive ? `${inactive} inactive / expired` : ''].filter(Boolean).join(' · ') : 'All supervisions confirmed'}</Text>
        </View>;
      })}
      <Pressable accessibilityRole="button" onPress={signOut} style={styles.signOut}><Text style={styles.signOutText}>Sign out</Text></Pressable>
    </ScrollView>
  </SafeAreaView>;
}

function Stat({ value, label }: { value: number; label: string }) {
  return <View style={styles.stat}><Text style={styles.statValue}>{value}</Text><Text style={styles.statLabel}>{label}</Text></View>;
}
function AttendanceStat({ value, label, attention = false }: { value: number | string; label: string; attention?: boolean }) {
  return <View style={[styles.attendanceStat, attention && styles.attendanceAttention]}>
    <Text style={styles.attendanceValue}>{value}</Text>
    <Text style={styles.attendanceLabel}>{label}</Text>
  </View>;
}
function QuickLink({ label, onPress }: { label: string; onPress: () => void }) {
  return <Pressable accessibilityRole="button" onPress={onPress} style={styles.quickLink}><Text style={styles.quickLinkText}>{label}</Text></Pressable>;
}

const styles = StyleSheet.create({
  safe: { backgroundColor: colors.paper, flex: 1 },
  content: { padding: 18, paddingBottom: 36 },
  identity: { alignItems: 'center', flexDirection: 'row', gap: 12, justifyContent: 'space-between' },
  identityCopy: { flex: 1 },
  avatar: { alignItems: 'center', backgroundColor: '#F3E7D5', borderRadius: 26, height: 52, justifyContent: 'center', width: 52 },
  avatarImage: { borderRadius: 26, height: 52, width: 52 },
  avatarText: { color: colors.accent, fontSize: 15, fontWeight: '800' },
  kicker: { color: colors.accent, fontSize: 10, fontWeight: '800', letterSpacing: 1.2, marginTop: 10 },
  title: { color: colors.ink, fontSize: 23, fontWeight: '800', marginTop: 8 },
  meta: { color: colors.muted, fontSize: 12, marginTop: 5 },
  stats: { flexDirection: 'row', gap: 8, marginTop: 18 },
  stat: { alignItems: 'center', backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, flex: 1, padding: 12 },
  statValue: { color: colors.ink, fontSize: 20, fontWeight: '800' },
  statLabel: { color: colors.muted, fontSize: 9, marginTop: 4, textAlign: 'center' },
  attendancePanel: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 9, borderWidth: 1, marginTop: 15, padding: 14 },
  attendanceScope: { color: colors.muted, fontSize: 11, marginTop: 5 },
  attendanceStats: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 12 },
  attendanceStat: { backgroundColor: colors.paper, borderColor: colors.line, borderRadius: 7, borderWidth: 1, minHeight: 65, padding: 10, width: '48%' },
  attendanceAttention: { borderTopColor: colors.warning, borderTopWidth: 3 },
  attendanceValue: { color: colors.ink, fontSize: 18, fontWeight: '800' },
  attendanceLabel: { color: colors.muted, fontSize: 10, marginTop: 4 },
  attendanceUnavailable: { color: colors.muted, fontSize: 11, lineHeight: 17, marginTop: 10 },
  quickLinks: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 14 },
  quickLink: { alignItems: 'center', backgroundColor: '#F3E7D5', borderRadius: 7, flexGrow: 1, justifyContent: 'center', minHeight: 43, paddingHorizontal: 10 },
  quickLinkText: { color: colors.accent, fontSize: 11, fontWeight: '700' },
  sectionHeading: { alignItems: 'center', flexDirection: 'row', justifyContent: 'space-between', marginTop: 24 },
  sectionTitle: { color: colors.ink, fontSize: 17, fontWeight: '800' },
  viewAll: { color: colors.accent, fontSize: 11, fontWeight: '700' },
  error: { color: colors.danger, fontSize: 13, marginTop: 16 },
  empty: { color: colors.muted, fontSize: 13, marginTop: 17 },
  emptySmall: { color: colors.muted, fontSize: 11, marginTop: 12 },
  card: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 9, borderWidth: 1, marginTop: 11, padding: 14 },
  student: { color: colors.ink, fontSize: 15, fontWeight: '800' },
  internship: { color: colors.ink, fontSize: 13, fontWeight: '700', marginTop: 9 },
  periodRow: { alignItems: 'center', borderTopColor: colors.line, borderTopWidth: 1, flexDirection: 'row', gap: 8, marginTop: 12, paddingTop: 10 },
  periodCopy: { flex: 1 },
  periodTitle: { color: colors.ink, fontSize: 12, fontWeight: '700' },
  periodMeta: { color: colors.muted, fontSize: 10, marginTop: 4 },
  periodComment: { color: colors.muted, fontSize: 10, fontStyle: 'italic', marginTop: 5 },
  periodAction: { backgroundColor: colors.accent, borderRadius: 6, paddingHorizontal: 9, paddingVertical: 8 },
  periodActionDone: { backgroundColor: '#F3E7D5' },
  periodActionText: { color: colors.white, fontSize: 9, fontWeight: '800' },
  periodActionDoneText: { color: colors.accent },
  periodActionExpired: { opacity: 0.5 },
  summary: { color: colors.warning, fontSize: 10, fontWeight: '700', marginTop: 12 },
  signOut: { alignItems: 'center', borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginTop: 22, padding: 12 },
  signOutText: { color: colors.ink, fontSize: 12, fontWeight: '700' },
});
