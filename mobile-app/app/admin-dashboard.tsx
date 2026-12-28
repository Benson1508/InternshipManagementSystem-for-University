import { useCallback, useEffect, useState, type ReactNode } from 'react';
import { Image, Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { router, useFocusEffect } from 'expo-router';
import { getAdminDashboard, getAdminEvaluations, getAdminReports, getAdminStudents, getUploadedAssetUrl, logout, updateAdminEvaluation } from '../lib/api';

const colors = {
  ink: '#2F3B52',
  muted: '#6B7789',
  paper: '#F7F9FC',
  white: '#FFFFFF',
  accent: '#3E6291',
  light: '#E4ECF7',
  line: '#E3E9F0',
  warning: '#E4B75B',
  danger: '#D08770',
  success: '#7FB69E',
  placement: '#0F8B85',
  placementLight: '#F0FAF9',
  placementLine: '#D0EDEA',
};

type Section = 'Overview' | 'Students' | 'Evaluations' | 'Reports';
type Dashboard = Awaited<ReturnType<typeof getAdminDashboard>>;
type Row = Record<string, string | number | null>;

export default function AdminDashboardScreen() {
  const [section, setSection] = useState<Section>('Overview');
  const [dashboard, setDashboard] = useState<Dashboard | null>(null);
  const [evaluations, setEvaluations] = useState<Row[]>([]);
  const [reports, setReports] = useState<Row[]>([]);
  const [students, setStudents] = useState<Row[]>([]);
  const [search, setSearch] = useState('');
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);

  const loadDashboard = useCallback(() => {
    setError('');
    setLoading(true);
    getAdminDashboard().then((response) => {
      setDashboard(response);
      setEvaluations(response.admin.admin_scope === 'faculty' ? response.pending_evaluations : response.approved_evaluations);
      setReports(response.pending_reports);
    }).catch((requestError) => {
      setError(requestError instanceof Error ? requestError.message : 'Unable to load admin data.');
    }).finally(() => setLoading(false));
  }, []);
  useFocusEffect(useCallback(() => { loadDashboard(); }, [loadDashboard]));

  useEffect(() => {
    if (section === 'Students') getAdminStudents(search).then((response) => setStudents(response.students)).catch((requestError) => setError(requestError instanceof Error ? requestError.message : 'Unable to load admin data.'));
    if (section === 'Evaluations') getAdminEvaluations().then((response) => setEvaluations(response.evaluations)).catch((requestError) => setError(requestError instanceof Error ? requestError.message : 'Unable to load admin data.'));
    if (section === 'Reports') getAdminReports().then((response) => setReports(response.reports)).catch((requestError) => setError(requestError instanceof Error ? requestError.message : 'Unable to load admin data.'));
  }, [section, search]);

  const updateEvaluation = async (evaluationId: number, action: 'approved' | 'rejected') => {
    try {
      await updateAdminEvaluation(evaluationId, action);
      setEvaluations((current) => current.filter((row) => Number(row.evaluation_id) !== evaluationId));
      setDashboard((current) => current ? {
        ...current,
        pending_evaluations: current.pending_evaluations.filter((row) => Number(row.evaluation_id) !== evaluationId),
        approved_evaluations: current.approved_evaluations.filter((row) => Number(row.evaluation_id) !== evaluationId),
      } : current);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Unable to update evaluation.');
    }
  };

  const adminName = dashboard?.admin.full_name || '';
  const email = dashboard?.admin.email || 'Administrator';
  const profilePhoto = dashboard?.admin.profile_photo;
  const isFacultyAdmin = dashboard?.admin.admin_scope === 'faculty';
  const scope = isFacultyAdmin ? 'Faculty administration' : 'Main administration';
  const canReviewEvaluations = Boolean(isFacultyAdmin);

  const metrics = dashboard ? [
    { label: isFacultyAdmin ? 'Students in your faculty' : 'Total students', value: dashboard.stats.total_students || 0 },
    { label: 'Total employers', value: dashboard.stats.total_employers || 0 },
    { label: 'Active internships', value: dashboard.stats.active_internships || 0 },
    { label: 'Pending placements', value: dashboard.pending_placement_count, attention: dashboard.pending_placement_count > 0 },
    { label: 'Pending applications', value: dashboard.pending_applications_count, attention: dashboard.pending_applications_count > 0 },
    { label: isFacultyAdmin ? 'Evaluations awaiting review' : 'Faculty-approved employer evaluations', value: dashboard.dashboard_evaluation_count, attention: isFacultyAdmin && dashboard.dashboard_evaluation_count > 0 },
    { label: isFacultyAdmin ? 'Supervisor scores awaiting review' : 'Faculty-approved supervisor scores', value: dashboard.university_evaluation_count, attention: isFacultyAdmin && dashboard.university_evaluation_count > 0 },
    { label: 'Pending reports', value: dashboard.stats.pending_reports || 0, attention: Number(dashboard.stats.pending_reports || 0) > 0 },
    { label: 'Average score', value: Number(dashboard.stats.avg_score || 0).toFixed(1) },
  ] : [];

  const title = section === 'Overview' ? `${isFacultyAdmin ? 'Faculty' : 'Main'} Admin Dashboard` : section;
  const subtitle = section !== 'Overview'
    ? ''
    : isFacultyAdmin
      ? 'Academic overview for your assigned faculty'
      : 'Overview of the internship management system';

  return <SafeAreaView style={styles.safeArea}>
    <View style={styles.topBar}>
      <View style={styles.heading}>
        <Text style={styles.kicker}>ADMIN WORKSPACE</Text>
        <Text style={styles.title}>{title}</Text>
        {subtitle ? <Text style={styles.subtitle}>{subtitle}</Text> : null}
      </View>
      <View style={styles.mark}>
        {profilePhoto
          ? <Image source={{ uri: getUploadedAssetUrl('avatars', profilePhoto) }} style={styles.profilePhoto} />
          : <Text style={styles.markText}>{adminName.split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase() || 'AD'}</Text>}
      </View>
    </View>
    <ScrollView contentContainerStyle={styles.content}>
      <Text style={styles.meta}>{adminName ? `${adminName} · ` : ''}{email}  •  {scope}</Text>
      <View style={styles.quickLinks}>
        <QuickLink label="All admin modules" onPress={() => router.push('/admin-modules')} />
        <QuickLink label="Contact Us inbox" onPress={() => router.push('/admin-contact-messages')} />
        <QuickLink label="Create or assign records" onPress={() => router.push('/admin-manage')} />
        <QuickLink label="Evaluation form templates" onPress={() => router.push('/admin-evaluation-templates')} />
        {isFacultyAdmin ? <QuickLink label="Faculty logbook format" onPress={() => router.push('/admin-logbook-template')} /> : null}
      </View>
      {error ? <Text accessibilityRole="alert" style={styles.error}>{error}</Text> : null}
      {loading ? <Text style={styles.loading}>Loading website data...</Text> : null}
      {section === 'Overview' && dashboard ? <Overview
        dashboard={dashboard}
        metrics={metrics}
        evaluations={evaluations}
        reports={reports}
        canReviewEvaluations={canReviewEvaluations}
        onSection={setSection}
        onEvaluation={updateEvaluation}
      /> : null}
      {section === 'Students' ? <ListSection title="Students" rows={students} search={search} onSearch={setSearch} fields={['full_name', 'student_number', 'course', 'faculty_name']} /> : null}
      {section === 'Evaluations' ? <ListSection title="Evaluations" rows={evaluations} fields={['student_name', 'company_name', 'internship_title', 'status']} /> : null}
      {section === 'Reports' ? <ListSection title="Reports" rows={reports} fields={['student_name', 'title', 'internship_title', 'status']} /> : null}
    </ScrollView>
    <View style={styles.tabBar}>
      {(['Overview', 'Students', 'Evaluations', 'Reports'] as Section[]).map((item) => <Pressable key={item} onPress={() => { setError(''); setSection(item); }} style={styles.tab}>
        <Text style={[styles.tabIcon, section === item && styles.active]}>{item === 'Overview' ? '⌂' : item === 'Students' ? 'S' : item === 'Evaluations' ? 'E' : '▤'}</Text>
        <Text style={[styles.tabText, section === item && styles.active]}>{item}</Text>
      </Pressable>)}
    </View>
    <Pressable onPress={async () => { await logout(); router.replace('/'); }} style={styles.logout}><Text style={styles.logoutText}>Sign out</Text></Pressable>
  </SafeAreaView>;
}

function QuickLink({ label, onPress }: { label: string; onPress: () => void }) {
  return <Pressable onPress={onPress} style={styles.quickLink}><Text style={styles.quickLinkText}>{label}</Text></Pressable>;
}

function Overview({ dashboard, metrics, evaluations, reports, canReviewEvaluations, onSection, onEvaluation }: {
  dashboard: Dashboard;
  metrics: Array<{ label: string; value: number | string; attention?: boolean }>;
  evaluations: Row[];
  reports: Row[];
  canReviewEvaluations: boolean;
  onSection: (section: Section) => void;
  onEvaluation: (evaluationId: number, action: 'approved' | 'rejected') => void;
}) {
  return <>
    <View style={styles.statsStrip}>
      {metrics.map((metric) => <View key={metric.label} style={[
        styles.metric,
        metric.attention && styles.metricAttention,
      ]}>
        <Text style={[styles.metricValue, metric.attention && styles.metricValueAttention]}>{metric.value}</Text>
        <Text style={styles.metricLabel}>{metric.label}</Text>
      </View>)}
    </View>

    {dashboard.attendance_summary.available ? <View style={styles.panel}>
      <PanelHeader title="Attendance today" />
      <View style={styles.attendanceMetrics}>
        <AttendanceMetric label="Present today" value={dashboard.attendance_summary.present_today} />
        <AttendanceMetric label="Absent today" value={dashboard.attendance_summary.absent_today} />
        <AttendanceMetric label="Needs review" value={dashboard.attendance_summary.needs_review} attention />
        <AttendanceMetric label="Average attendance" value={`${Number(dashboard.attendance_summary.average_attendance).toFixed(1)}%`} />
      </View>
    </View> : <Text style={styles.warningBox}>Attendance dashboard data is unavailable until the attendance workflow migrations are applied.</Text>}

    {!dashboard.university_evaluations_enabled ? <Text style={styles.warningBox}>
      University supervisor evaluations are not enabled in the database yet. Import the university supervisor evaluations migration, then reload this page.
    </Text> : null}

    {dashboard.combined_marks_preview.length ? <View style={styles.panel}>
      <PanelHeader title="Faculty-approved Combined Marks" action="Combined marks register" onPress={() => router.push('/admin-modules')} />
      {dashboard.combined_marks_preview.map((row, index) => <View key={String(row.student_id || index)} style={styles.marksRow}>
        <Text style={styles.rowTitle}>{String(row.student_name || 'Student')}</Text>
        <Text style={styles.rowDetail}>{String(row.internship_title || 'No internship')}</Text>
        <Text style={styles.rowDetail}>1st lecturer: {formatScore(row.first_supervision_score_out_of_40)} · 2nd lecturer: {formatScore(row.second_supervision_score_out_of_40)}</Text>
        <Text style={styles.rowDetail}>Employer: {formatScore(row.employer_score_out_of_40)} · Combined: {formatScore(row.combined_average_out_of_40)}</Text>
      </View>)}
    </View> : null}

    <MonthlyActivityChart rows={dashboard.monthly_activity} facultyScoped={dashboard.admin.admin_scope === 'faculty'} />
    <Queue
      title="Contact Us Messages"
      rows={dashboard.recent_contact_messages}
      empty="No Contact Us messages have been received yet."
      onPress={() => router.push('/admin-contact-messages')}
      actionLabel={`Open Inbox${dashboard.unread_contact_message_count > 0 ? ` (${dashboard.unread_contact_message_count} new)` : ''}`}
      renderRow={(row) => <View style={styles.contactCopy}>
        <Text style={styles.rowTitle}>{String(row.sender_email || '')}</Text>
        <Text style={styles.rowDetail}>{String(row.message || '').replace(/\s+/g, ' ').slice(0, 120)}{String(row.message || '').length > 120 ? '…' : ''}</Text>
        {!Number(row.is_read) ? <Text style={styles.newBadge}>New</Text> : null}
        <Text style={styles.rowTime}>{String(row.created_at || '')}</Text>
      </View>}
    />

    {dashboard.university_evaluations_enabled ? <Queue
      title={dashboard.admin.admin_scope === 'main' ? 'Faculty-approved University Supervisor Scores' : 'University Supervisor Scores Awaiting Review'}
      rows={dashboard.university_evaluations}
      empty={dashboard.admin.admin_scope === 'main' ? 'No faculty-approved university supervisor scores yet.' : 'No supervisor scores are awaiting review in your faculty.'}
      onPress={() => router.push('/admin-modules')}
      actionLabel={`View All (${dashboard.university_evaluation_count})`}
      renderRow={(row) => <View style={styles.rowCopy}>
        <Text style={styles.rowTitle}>{String(row.student_name || '')}</Text>
        <Text style={styles.rowDetail}>{String(row.student_number || '')} · {String(row.internship_title || '')}</Text>
        {dashboard.admin.admin_scope === 'main' ? <Text style={styles.rowDetail}>{String(row.faculty_name || '')}</Text> : null}
        <Text style={styles.rowTime}>{universityEvaluationTotal(row)} / 40 points · {String(row.submitted_at || '')}</Text>
      </View>}
    /> : null}

    {dashboard.pending_placement_count > 0 ? <Queue
      title="Pending Placement Submissions"
      rows={dashboard.pending_placements}
      empty="No pending placements."
      onPress={() => router.push('/admin-modules')}
      actionLabel={`View All (${dashboard.pending_placement_count})`}
      variant="placement"
      renderRow={(row) => <View style={styles.rowCopy}>
        <Text style={styles.rowTitle}>{String(row.student_name || '')}</Text>
        <Text style={styles.rowDetail}>{String(row.student_number || '')} · {String(row.company_name || '')}</Text>
        {dashboard.admin.admin_scope === 'main' ? <Text style={styles.placementFaculty}>{String(row.faculty_name || '')}</Text> : null}
        <Text style={styles.rowTime}>{String(row.submitted_at || '')}</Text>
      </View>}
    /> : null}

    <Queue
      title={dashboard.admin.admin_scope === 'main' ? 'Faculty-approved Employer Evaluations' : 'Evaluations Awaiting Faculty Review'}
      rows={evaluations}
      empty={dashboard.admin.admin_scope === 'main' ? 'No faculty-approved employer evaluations are available.' : 'No evaluations are awaiting review in your faculty.'}
      onPress={() => onSection('Evaluations')}
      actionLabel={`View All (${dashboard.dashboard_evaluation_count})`}
      onEvaluation={canReviewEvaluations ? onEvaluation : undefined}
      renderRow={(row) => <View style={styles.rowCopy}>
        <Text style={styles.rowTitle}>{String(row.student_name || '')}</Text>
        <Text style={styles.rowDetail}>{String(row.student_number || '')} · {String(row.company_name || '')}</Text>
        {dashboard.admin.admin_scope === 'main' ? <Text style={styles.rowDetail}>Faculty-approved</Text> : null}
        <Text style={styles.rowTime}>{String(row.submitted_at || '')}</Text>
      </View>}
    />
    <Queue
      title="Pending Reports"
      rows={reports}
      empty={`No pending reports${dashboard.admin.admin_scope === 'main' ? '' : ' in your faculty'}.`}
      onPress={() => onSection('Reports')}
      actionLabel={Number(dashboard.stats.pending_reports || 0) > 0 ? `View All (${dashboard.stats.pending_reports})` : undefined}
      renderRow={(row) => <View style={styles.rowCopy}>
        <Text style={styles.rowTitle}>{String(row.student_name || '')}</Text>
        <Text style={styles.rowDetail}>{String(row.student_number || '')} · {String(row.internship_title || '')}</Text>
        <Text style={styles.rowTime}>{String(row.submission_date || '')}</Text>
      </View>}
    />

    <View style={styles.panel}>
      <PanelHeader title="Students by Faculty" action="All Students" onPress={() => onSection('Students')} />
      {dashboard.students_by_faculty.length ? dashboard.students_by_faculty.map((row, index) => <View key={String(row.faculty_id || index)} style={styles.facultyRow}>
        <Text style={styles.facultyNumber}>{index + 1}</Text>
        <Text style={styles.facultyName}>{String(row.faculty_name || '')}</Text>
        <Text style={styles.facultyCount}>{Number(row.student_count || 0).toLocaleString()}</Text>
      </View>) : <Text style={styles.empty}>No faculties are available.</Text>}
    </View>

    <Queue
      title="Recent Students"
      rows={dashboard.recent_students}
      empty={`No students${dashboard.admin.admin_scope === 'main' ? ' registered yet' : ' in your faculty'}.`}
      onPress={() => onSection('Students')}
      actionLabel="View All"
      renderRow={(row) => <View style={styles.rowCopy}>
        <Text style={styles.rowTitle}>{String(row.full_name || '')}</Text>
        <Text style={styles.rowDetail}>{String(row.student_number || '')} · {String(row.faculty_name || '')}</Text>
      </View>}
    />
    <Queue
      title="Recent Internships"
      rows={dashboard.recent_internships}
      empty={`No internships assigned${dashboard.admin.admin_scope === 'main' ? ' yet' : ' in your faculty'}.`}
      onPress={() => router.push('/admin-modules')}
      actionLabel="View All"
      renderRow={(row) => <View style={styles.recentInternship}>
        <View style={styles.rowCopy}>
          <Text style={styles.rowTitle}>{String(row.student_name || '')}</Text>
          <Text style={styles.rowDetail}>→ {String(row.company_name || '')}</Text>
        </View>
        <Text style={[styles.statusBadge, row.status === 'completed' ? styles.statusCompleted : row.status === 'in_progress' ? styles.statusInProgress : styles.statusPending]}>{String(row.status || '').replace('_', ' ')}</Text>
      </View>}
    />
    {dashboard.admin.admin_scope === 'main' ? <Queue
      title="Recent Activity Log"
      rows={dashboard.recent_activities}
      empty="No recent activity."
      onPress={() => router.push('/admin-modules')}
      actionLabel="View All"
      renderRow={(row) => <View style={styles.rowCopy}>
        <Text style={styles.activityCopy}><Text style={styles.activityActor}>{String(row.actor_email || 'System')}</Text> {String(row.action || '').replace(/_/g, ' ')} {String(row.entity_type || '')}</Text>
        <Text style={styles.rowDetail}>{String(row.details || '')}</Text>
        <Text style={styles.rowTime}>{String(row.created_at || '')}</Text>
      </View>}
    /> : null}
  </>;
}

function AttendanceMetric({ label, value, attention = false }: { label: string; value: number | string; attention?: boolean }) {
  return <View style={[styles.attendanceMetric, attention && styles.attendanceMetricAttention]}>
    <Text style={[styles.attendanceMetricValue, attention && styles.attendanceMetricValueAttention]}>{value}</Text>
    <Text style={styles.metricLabel}>{label}</Text>
  </View>;
}

function PanelHeader({ title, action, onPress }: { title: string; action?: string; onPress?: () => void }) {
  return <View style={styles.panelHeader}>
    <Text style={styles.panelTitle}>{title}</Text>
    {action && onPress ? <Pressable onPress={onPress}><Text style={styles.viewAll}>{action}</Text></Pressable> : null}
  </View>;
}

function Queue({ title, rows, empty, onPress, actionLabel, onEvaluation, renderRow, variant }: {
  title: string;
  rows: Row[];
  empty: string;
  onPress: () => void;
  actionLabel?: string;
  onEvaluation?: (evaluationId: number, action: 'approved' | 'rejected') => void;
  renderRow: (row: Row) => ReactNode;
  variant?: 'placement';
}) {
  return <View style={[styles.panel, variant === 'placement' && styles.placementPanel]}>
    <PanelHeader title={title} action={actionLabel} onPress={onPress} />
    {rows.length ? rows.slice(0, 5).map((row, index) => <View key={String(row.evaluation_id || row.report_id || row.placement_id || row.contact_message_id || row.student_id || index)} style={[styles.queueRow, variant === 'placement' && styles.placementRow]}>
      <Pressable style={styles.queueBody} onPress={onPress}>{renderRow(row)}</Pressable>
      {row.evaluation_id && onEvaluation
        ? <View style={styles.rowActions}>
          <Pressable onPress={() => onEvaluation(Number(row.evaluation_id), 'approved')}><Text style={styles.approve}>Approve</Text></Pressable>
          <Pressable onPress={() => onEvaluation(Number(row.evaluation_id), 'rejected')}><Text style={styles.reject}>Reject</Text></Pressable>
        </View>
        : <Pressable accessibilityRole="button" accessibilityLabel={`View ${title}`} onPress={onPress}><Text style={styles.chevron}>›</Text></Pressable>}
    </View>) : <Text style={styles.empty}>{empty}</Text>}
  </View>;
}

function MonthlyActivityChart({ rows, facultyScoped }: { rows: Dashboard['monthly_activity']; facultyScoped: boolean }) {
  const maximum = Math.max(1, ...rows.flatMap((row) => [row.internships, row.students]));
  return <View style={styles.panel}>
    <View style={styles.panelHeader}>
      <Text style={styles.panelTitle}>Monthly Activity</Text>
      <Text style={styles.chartSubtitle}>Last 6 months{facultyScoped ? ' · your faculty only' : ''}</Text>
    </View>
    <View style={styles.legend}>
      <View style={styles.legendItem}><View style={[styles.legendDot, styles.internshipDot]} /><Text style={styles.legendText}>Internships</Text></View>
      <View style={styles.legendItem}><View style={[styles.legendDot, styles.studentDot]} /><Text style={styles.legendText}>Students</Text></View>
    </View>
    <View accessibilityLabel="Monthly internship and student activity" style={styles.chart}>
      {rows.map((row) => <View key={row.month} style={styles.chartMonth}>
        <View style={styles.chartBars}>
          <View style={[styles.chartBar, styles.internshipBar, { height: Math.max(2, row.internships / maximum * 102) }]} />
          <View style={[styles.chartBar, styles.studentBar, { height: Math.max(2, row.students / maximum * 102) }]} />
        </View>
        <Text style={styles.chartMonthLabel}>{row.month}</Text>
      </View>)}
    </View>
  </View>;
}

function ListSection({ title, rows, fields, search, onSearch }: { title: string; rows: Row[]; fields: string[]; search?: string; onSearch?: (value: string) => void }) {
  return <View style={styles.listPanel}>
    {onSearch ? <TextInput placeholder="Search students" placeholderTextColor="#94A3B8" value={search} onChangeText={onSearch} style={styles.search} /> : null}
    <Text style={styles.panelTitle}>{title}</Text>
    {rows.length === 0 ? <Text style={styles.empty}>No records found.</Text> : rows.map((row, index) => <View key={String(row.student_id || row.evaluation_id || row.report_id || index)} style={styles.listRow}>
      <Text style={styles.rowTitle}>{String(row[fields[0]] || 'Record')}</Text>
      {fields.slice(1).map((field) => <Text key={field} style={styles.rowDetail}>{String(row[field] || '')}</Text>)}
    </View>)}
  </View>;
}

function formatScore(value: string | number | null) {
  return value === null || value === undefined ? '—' : Number(value).toFixed(2);
}

function universityEvaluationTotal(row: Row) {
  return ['score_technical_learning', 'score_planning_organising', 'score_professionalism', 'score_communication', 'score_motivation_commitment', 'score_responsiveness_flexibility', 'score_analysis_judgement']
    .reduce((total, key) => total + Number(row[key] || 0), 0);
}

const styles = StyleSheet.create({
  safeArea: { backgroundColor: colors.paper, flex: 1 },
  topBar: { alignItems: 'center', backgroundColor: colors.white, borderBottomColor: colors.line, borderBottomWidth: 1, flexDirection: 'row', justifyContent: 'space-between', paddingHorizontal: 20, paddingVertical: 13 },
  heading: { flex: 1 },
  mark: { alignItems: 'center', backgroundColor: colors.light, borderRadius: 22, height: 44, justifyContent: 'center', width: 44 },
  markText: { color: colors.accent, fontSize: 13, fontWeight: '800' },
  kicker: { color: colors.accent, fontSize: 10, fontWeight: '800', letterSpacing: 1.3 },
  title: { color: colors.ink, fontSize: 21, fontWeight: '800', marginTop: 4 },
  subtitle: { color: colors.muted, fontSize: 11, marginTop: 3 },
  profilePhoto: { borderRadius: 22, height: 44, width: 44 },
  content: { padding: 18, paddingBottom: 76 },
  meta: { color: colors.muted, fontSize: 12, marginBottom: 10 },
  quickLinks: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 8 },
  quickLink: { backgroundColor: colors.light, borderRadius: 7, paddingHorizontal: 11, paddingVertical: 9 },
  quickLinkText: { color: colors.accent, fontSize: 11, fontWeight: '700' },
  error: { color: colors.danger, fontSize: 12, lineHeight: 18, marginVertical: 10 },
  loading: { color: colors.muted, fontSize: 12, marginTop: 12 },
  statsStrip: { flexDirection: 'row', flexWrap: 'wrap', gap: 10, marginTop: 18, marginBottom: 14 },
  metric: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, minHeight: 92, padding: 14, width: '48%' },
  metricAttention: { backgroundColor: '#FDF9EF', borderTopColor: colors.warning, borderTopWidth: 3 },
  metricValue: { color: colors.ink, fontSize: 24, fontWeight: '800' },
  metricValueAttention: { color: '#8A6D2A' },
  metricLabel: { color: colors.muted, fontSize: 11, marginTop: 6 },
  attendanceMetrics: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  attendanceMetric: { backgroundColor: colors.paper, borderColor: colors.line, borderRadius: 7, borderWidth: 1, minHeight: 72, padding: 11, width: '48%' },
  attendanceMetricAttention: { backgroundColor: '#FDF9EF', borderTopColor: colors.warning, borderTopWidth: 3 },
  attendanceMetricValue: { color: colors.ink, fontSize: 20, fontWeight: '800' },
  attendanceMetricValueAttention: { color: '#8A6D2A' },
  warningBox: { backgroundColor: '#FFF8E8', borderColor: colors.warning, borderRadius: 7, borderWidth: 1, color: colors.ink, fontSize: 12, lineHeight: 18, marginBottom: 12, padding: 12 },
  panel: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginBottom: 12, padding: 14 },
  panelHeader: { alignItems: 'flex-start', flexDirection: 'row', gap: 8, justifyContent: 'space-between', marginBottom: 9 },
  panelTitle: { color: colors.ink, flex: 1, fontSize: 15, fontWeight: '800' },
  viewAll: { color: colors.accent, fontSize: 11, fontWeight: '700', textAlign: 'right' },
  chartSubtitle: { color: colors.muted, fontSize: 10, textAlign: 'right' },
  legend: { flexDirection: 'row', gap: 16, marginBottom: 8 },
  legendItem: { alignItems: 'center', flexDirection: 'row', gap: 5 },
  legendDot: { borderRadius: 5, height: 9, width: 9 },
  internshipDot: { backgroundColor: colors.accent },
  studentDot: { backgroundColor: colors.success },
  legendText: { color: colors.muted, fontSize: 10 },
  chart: { alignItems: 'flex-end', borderBottomColor: colors.line, borderBottomWidth: 1, flexDirection: 'row', height: 137, justifyContent: 'space-around', paddingTop: 10 },
  chartMonth: { alignItems: 'center', flex: 1, height: '100%', justifyContent: 'flex-end' },
  chartBars: { alignItems: 'flex-end', flexDirection: 'row', gap: 3, height: 108, justifyContent: 'center' },
  chartBar: { borderTopLeftRadius: 3, borderTopRightRadius: 3, minHeight: 2, width: 10 },
  internshipBar: { backgroundColor: colors.accent },
  studentBar: { backgroundColor: colors.success },
  chartMonthLabel: { color: colors.muted, fontSize: 9, paddingTop: 5 },
  queueRow: { alignItems: 'center', borderTopColor: colors.line, borderTopWidth: 1, flexDirection: 'row', gap: 8, paddingVertical: 11 },
  queueBody: { flex: 1 },
  rowCopy: { flex: 1 },
  rowTitle: { color: colors.ink, fontSize: 12, fontWeight: '700' },
  rowDetail: { color: colors.muted, fontSize: 10, lineHeight: 15, marginTop: 3 },
  rowTime: { color: colors.muted, fontSize: 10, marginTop: 5 },
  contactCopy: { flex: 1 },
  newBadge: { alignSelf: 'flex-start', backgroundColor: colors.light, borderRadius: 10, color: colors.accent, fontSize: 9, fontWeight: '800', marginTop: 4, overflow: 'hidden', paddingHorizontal: 8, paddingVertical: 3 },
  chevron: { color: colors.muted, fontSize: 22 },
  empty: { color: colors.muted, fontSize: 12, paddingVertical: 14 },
  rowActions: { alignItems: 'flex-end', gap: 7 },
  approve: { color: '#2D6B56', fontSize: 10, fontWeight: '800' },
  reject: { color: colors.danger, fontSize: 10, fontWeight: '800' },
  placementPanel: { borderLeftColor: colors.placement, borderLeftWidth: 4 },
  placementRow: { backgroundColor: colors.placementLight, borderColor: colors.placementLine, borderRadius: 7, borderWidth: 1, marginTop: 7, paddingHorizontal: 9 },
  placementFaculty: { alignSelf: 'flex-start', backgroundColor: '#E4F3F1', borderRadius: 10, color: colors.placement, fontSize: 9, fontWeight: '700', marginTop: 4, overflow: 'hidden', paddingHorizontal: 8, paddingVertical: 3 },
  marksRow: { borderTopColor: colors.line, borderTopWidth: 1, paddingVertical: 10 },
  facultyRow: { alignItems: 'center', borderTopColor: colors.line, borderTopWidth: 1, flexDirection: 'row', gap: 10, paddingVertical: 11 },
  facultyNumber: { color: colors.muted, fontSize: 11, width: 20 },
  facultyName: { color: colors.ink, flex: 1, fontSize: 12, fontWeight: '600' },
  facultyCount: { color: colors.muted, fontSize: 12 },
  recentInternship: { alignItems: 'center', borderTopColor: colors.line, borderTopWidth: 1, flexDirection: 'row', gap: 8, paddingVertical: 11 },
  statusBadge: { borderRadius: 12, fontSize: 9, fontWeight: '700', overflow: 'hidden', paddingHorizontal: 9, paddingVertical: 4, textTransform: 'capitalize' },
  statusPending: { backgroundColor: '#FDF7EB', color: '#8A6D2A' },
  statusInProgress: { backgroundColor: colors.light, color: '#2A4A6F' },
  statusCompleted: { backgroundColor: '#EDF7F3', color: '#2D6B56' },
  activityCopy: { color: colors.ink, fontSize: 12, lineHeight: 17 },
  activityActor: { color: colors.accent, fontWeight: '700' },
  listPanel: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginTop: 16, padding: 14 },
  search: { borderColor: colors.line, borderRadius: 8, borderWidth: 1, color: colors.ink, marginBottom: 16, paddingHorizontal: 12, paddingVertical: 11 },
  listRow: { borderTopColor: colors.line, borderTopWidth: 1, paddingVertical: 12 },
  tabBar: { backgroundColor: colors.white, borderTopColor: colors.line, borderTopWidth: 1, flexDirection: 'row', paddingVertical: 8 },
  tab: { alignItems: 'center', flex: 1 },
  tabIcon: { color: colors.muted, fontSize: 17 },
  tabText: { color: colors.muted, fontSize: 9, marginTop: 3 },
  active: { color: colors.accent, fontWeight: '800' },
  logout: { alignItems: 'center', backgroundColor: colors.white, paddingBottom: 8 },
  logoutText: { color: colors.muted, fontSize: 12, fontWeight: '700' },
});
