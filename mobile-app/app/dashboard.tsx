import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import {
  Alert,
  Image,
  Pressable,
  SafeAreaView,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { getStudentDashboard, getUploadedAssetUrl, logout } from '../lib/api';

const colors = {
  ink: '#2F3B52',
  muted: '#6B7789',
  paper: '#F7F9FC',
  white: '#FFFFFF',
  accent: '#C4884B',
  accentLight: '#F3E7D5',
  success: '#7FB69E',
  warning: '#E4B75B',
  line: '#E3E9F0',
};

type Application = {
  application_id: number;
  company_name: string;
  title: string;
  status: string;
};

export default function DashboardScreen() {
  const [activeTab, setActiveTab] = useState('Overview');
  const [studentName, setStudentName] = useState('Student');
  const [profilePhoto, setProfilePhoto] = useState<string | null>(null);
  const [course, setCourse] = useState('Loading profile...');
  const [stats, setStats] = useState({ applications: 0, reports: 0, evaluations: 0 });
  const [applications, setApplications] = useState<Application[]>([]);
  const [journey, setJourney] = useState({ status: 'Loading journey...', progress: 0 });
  const [nextSteps, setNextSteps] = useState<Array<{ key: string; title: string; description: string; complete: boolean; progress: number; route: string }>>([]);
  const [loadError, setLoadError] = useState('');

  const loadDashboard = useCallback(() => {
    setLoadError('');
    getStudentDashboard().then((response) => {
      setStudentName(response.student.full_name || 'Student');
      setProfilePhoto(response.student.profile_photo || null);
      setCourse(response.student.course || 'Internship student');
      setApplications(response.applications);
      setJourney(response.journey);
      setNextSteps(response.next_steps || []);
      setStats({
        applications: response.stats.applications ?? 0,
        reports: response.stats.reports ?? 0,
        evaluations: response.stats.evaluations ?? 0,
      });
    }).catch((requestError) => {
      setLoadError(requestError instanceof Error ? requestError.message : 'Unable to load your database records.');
    });
  }, []);
  useFocusEffect(useCallback(() => { loadDashboard(); }, [loadDashboard]));

  const openTab = (tab: string) => {
    setActiveTab(tab);
    const destinations: Record<string, string> = {
      Opportunities: '/student-opportunities',
      Applications: '/student-applications',
      Profile: '/student-profile',
      Support: '/student-support',
      Portfolio: '/student-portfolio',
    };
    if (destinations[tab]) router.push(destinations[tab] as never);
  };

  return (
    <SafeAreaView style={styles.safeArea}>
      <View style={styles.topBar}>
        <Pressable onPress={() => router.push('/student-notifications')} style={[styles.bellButton, { marginLeft: 'auto' }]}>
          <Text style={styles.bell}></Text>
          <View style={styles.notificationDot} />
        </Pressable>
      </View>

      <ScrollView contentContainerStyle={styles.content} showsVerticalScrollIndicator={false}>
        <View style={styles.header}>
          <View>
            <Text style={styles.kicker}>STUDENT DASHBOARD</Text>
            <Text style={styles.greeting}>Welcome back, {studentName}</Text>
            <Text style={styles.meta}>{course}</Text>
          </View>
          <Pressable accessibilityRole="button" accessibilityLabel="Edit profile" onPress={() => router.push('/student-profile')} style={styles.avatar}>
            {profilePhoto
              ? <Image source={{ uri: getUploadedAssetUrl('avatars', profilePhoto) }} style={styles.avatarImage} />
              : <Text style={styles.avatarText}>{studentName.split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase()}</Text>}
          </Pressable>
        </View>

        <View style={styles.statusPanel}>
          <View style={styles.statusTopLine}>
            <View>
              <Text style={styles.statusLabel}>INTERNSHIP JOURNEY</Text>
              <Text style={styles.statusTitle}>{loadError ? 'Connection unavailable' : journey.status}</Text>
            </View>
              <Text style={styles.statusValue}>{journey.progress}%</Text>
          </View>
          <View style={styles.progressTrack}>
              <View style={[styles.progressFill, { width: `${journey.progress}%` }]} />
          </View>
          <Text style={styles.statusHint}>Keep your applications and reports up to date.</Text>
        </View>

        <View style={styles.statsRow}>
          <Stat value={String(stats.applications)} label="Applications" />
          <Stat value={String(stats.reports)} label="Reports" />
          <Stat value={String(stats.evaluations)} label="Evaluation" />
        </View>

        <Text style={styles.sectionTitle}>Next steps</Text>
        {nextSteps.map((step) => (
          <Pressable key={step.key} onPress={() => router.push(`/${step.route}` as never)} style={styles.nextStep}>
            <View style={styles.nextStepCopy}>
              <Text style={styles.nextStepTitle}>{step.complete ? 'Done - ' : ''}{step.title}</Text>
              <Text style={styles.nextStepDescription}>{step.description}</Text>
            </View>
            <Text style={styles.nextStepProgress}>{step.progress}%</Text>
          </Pressable>
        ))}

        <View style={styles.sectionHeader}>
          <Text style={styles.sectionTitle}>My applications</Text>
          <Pressable onPress={() => openTab('Applications')}><Text style={styles.viewAll}>View all</Text></Pressable>
        </View>
        {loadError ? <Text style={styles.error}>{loadError}</Text> : null}
        {!loadError && applications.length === 0 ? <Text style={styles.emptyState}>No applications found in your website account.</Text> : null}
        {applications.map((application) => {
          const statusColor = application.status === 'approved' ? colors.success : colors.warning;
          return <Pressable key={application.application_id} style={({ pressed }) => [styles.applicationCard, pressed && styles.pressed]}>
            <View style={[styles.companyMark, { backgroundColor: statusColor }]}>
              <Text style={styles.companyMarkText}>{application.company_name.slice(0, 1)}</Text>
            </View>
            <View style={styles.actionCopy}>
              <Text style={styles.actionTitle}>{application.title}</Text>
              <Text style={styles.actionDetail}>{application.company_name}</Text>
            </View>
            <Text style={[styles.statusBadge, { color: statusColor === colors.success ? '#4B816A' : '#9A741D' }]}>{application.status.replace('_', ' ')}</Text>
          </Pressable>;
        })}

        <Text style={styles.sectionTitle}>Quick actions</Text>
        <View style={styles.quickGrid}>
          <QuickAction label="Browse opportunities" icon="⌕" onPress={() => openTab('Opportunities')} />
          <QuickAction label="My applications" icon="▣" onPress={() => openTab('Applications')} />
          <QuickAction label="Submit or track reports" icon="▤" onPress={() => router.push('/student-reports')} />
          <QuickAction label="My evaluation" icon="" onPress={() => router.push('/student-evaluation')} />
          <QuickAction label="My profile" icon="◯" onPress={() => openTab('Profile')} />
          <QuickAction label="My internships" icon="▥" onPress={() => router.push('/student-internships')} />
          <QuickAction label="Placement submissions" icon="▧" onPress={() => router.push('/student-placements')} />
          <QuickAction label="Internship guidelines" icon="ⓘ" onPress={() => router.push('/student-guidelines')} />
          <QuickAction label="Attendance" icon="✓" onPress={() => router.push('/student-attendance')} />
          <QuickAction label="Weekly logbooks" icon="▤" onPress={() => router.push('/student-logbooks')} />
          <QuickAction label="Student support" icon="?" onPress={() => openTab('Support')} />
          <QuickAction label="Internship portfolio" icon="★" onPress={() => openTab('Portfolio')} />
        </View>

        <Pressable onPress={async () => { await logout(); router.replace('/'); }} style={styles.signOutButton}>
          <Text style={styles.signOutText}>Sign out</Text>
        </Pressable>
      </ScrollView>

      <View style={styles.tabBar}>
        {['Overview', 'Opportunities', 'Applications', 'Profile'].map((tab) => (
          <Pressable key={tab} onPress={() => openTab(tab)} style={styles.tabItem}>
            <Text style={[styles.tabIcon, activeTab === tab && styles.tabActive]}>{tab === 'Overview' ? '⌂' : tab === 'Opportunities' ? '◫' : tab === 'Applications' ? '▣' : '◯'}</Text>
            <Text style={[styles.tabLabel, activeTab === tab && styles.tabActive]}>{tab}</Text>
          </Pressable>
        ))}
      </View>
    </SafeAreaView>
  );
}

function Stat({ value, label }: { value: string; label: string }) {
  return <View style={styles.stat}><Text style={styles.statValue}>{value}</Text><Text style={styles.statLabel}>{label}</Text></View>;
}

function QuickAction({ label, icon, onPress }: { label: string; icon: string; onPress: () => void }) {
  return <Pressable onPress={onPress} style={({ pressed }) => [styles.quickAction, pressed && styles.pressed]}><Text style={styles.quickIcon}>{icon}</Text><Text style={styles.quickLabel}>{label}</Text><Text style={styles.chevron}>›</Text></Pressable>;
}

const styles = StyleSheet.create({
  safeArea: { backgroundColor: colors.paper, flex: 1 },
  topBar: { alignItems: 'center', backgroundColor: colors.white, borderBottomColor: colors.line, borderBottomWidth: 1, flexDirection: 'row', justifyContent: 'space-between', paddingHorizontal: 18, paddingVertical: 12 },
  brandRow: { alignItems: 'center', flexDirection: 'row' },
  brandMark: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 5, height: 31, justifyContent: 'center', width: 31 },
  brandMarkText: { color: colors.white, fontSize: 11, fontWeight: '800' },
  brandName: { color: colors.ink, fontSize: 14, fontWeight: '700', marginLeft: 9 },
  bellButton: { padding: 5, position: 'relative' },
  bell: { color: colors.muted, fontSize: 24, lineHeight: 25 },
  notificationDot: { backgroundColor: colors.accent, borderColor: colors.white, borderRadius: 5, borderWidth: 2, height: 10, position: 'absolute', right: 3, top: 3, width: 10 },
  content: { padding: 18, paddingBottom: 32 },
  header: { alignItems: 'center', flexDirection: 'row', justifyContent: 'space-between', paddingTop: 10 },
  kicker: { color: colors.accent, fontSize: 10, fontWeight: '800', letterSpacing: 1.3 },
  greeting: { color: colors.ink, fontSize: 23, fontWeight: '800', marginTop: 7 },
  meta: { color: colors.muted, fontSize: 12, marginTop: 5 },
  avatar: { alignItems: 'center', backgroundColor: colors.accentLight, borderRadius: 23, height: 46, justifyContent: 'center', width: 46 },
  avatarImage: { borderRadius: 23, height: 46, width: 46 },
  avatarText: { color: colors.accent, fontSize: 13, fontWeight: '800' },
  statusPanel: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginTop: 22, padding: 18 },
  statusTopLine: { flexDirection: 'row', justifyContent: 'space-between' },
  statusLabel: { color: colors.muted, fontSize: 10, fontWeight: '800', letterSpacing: 1.1 },
  statusTitle: { color: colors.ink, fontSize: 16, fontWeight: '700', marginTop: 6 },
  statusValue: { color: colors.accent, fontSize: 15, fontWeight: '800' },
  progressTrack: { backgroundColor: '#334155', borderRadius: 5, height: 8, marginTop: 18, overflow: 'hidden' },
  progressFill: { backgroundColor: colors.accent, borderRadius: 5, height: '100%', width: '60%' },
  statusHint: { color: colors.muted, fontSize: 12, marginTop: 13 },
  statsRow: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, flexDirection: 'row', justifyContent: 'space-around', marginTop: 14, paddingVertical: 15 },
  stat: { alignItems: 'center', flex: 1 },
  statValue: { color: colors.ink, fontSize: 21, fontWeight: '800' },
  statLabel: { color: colors.muted, fontSize: 11, marginTop: 3 },
  nextStep: { alignItems: 'center', backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, flexDirection: 'row', marginBottom: 7, padding: 12 },
  nextStepCopy: { flex: 1, paddingRight: 10 },
  nextStepTitle: { color: colors.ink, fontSize: 12, fontWeight: '800' },
  nextStepDescription: { color: colors.muted, fontSize: 10, lineHeight: 15, marginTop: 3 },
  nextStepProgress: { color: colors.accent, fontSize: 12, fontWeight: '800' },
  sectionHeader: { alignItems: 'center', flexDirection: 'row', justifyContent: 'space-between', marginTop: 26 },
  sectionTitle: { color: colors.ink, fontSize: 17, fontWeight: '800', marginBottom: 13, marginTop: 25 },
  viewAll: { color: colors.accent, fontSize: 12, fontWeight: '700', marginTop: 12 },
  applicationCard: { alignItems: 'center', backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, flexDirection: 'row', marginBottom: 9, padding: 13 },
  companyMark: { alignItems: 'center', borderRadius: 6, height: 38, justifyContent: 'center', width: 38 },
  companyMarkText: { color: colors.white, fontSize: 17, fontWeight: '800' },
  pressed: { opacity: 0.7 },
  actionCopy: { flex: 1, marginLeft: 13 },
  actionTitle: { color: colors.ink, fontSize: 13, fontWeight: '700' },
  actionDetail: { color: colors.muted, fontSize: 12, marginTop: 4 },
  statusBadge: { fontSize: 10, fontWeight: '700' },
  emptyState: { color: colors.muted, fontSize: 12, paddingVertical: 8 },
  error: { color: '#B45F4B', fontSize: 12, lineHeight: 18, marginTop: 10 },
  quickGrid: { gap: 9 },
  quickAction: { alignItems: 'center', backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, flexDirection: 'row', padding: 14 },
  quickIcon: { color: colors.accent, fontSize: 21, width: 32 },
  quickLabel: { color: colors.ink, flex: 1, fontSize: 13, fontWeight: '700' },
  chevron: { color: colors.muted, fontSize: 28, fontWeight: '300', marginLeft: 8 },
  signOutButton: { alignItems: 'center', marginTop: 20, paddingVertical: 10 },
  signOutText: { color: colors.muted, fontSize: 13, fontWeight: '700' },
  tabBar: { backgroundColor: colors.white, borderTopColor: colors.line, borderTopWidth: 1, flexDirection: 'row', paddingBottom: 6, paddingTop: 8 },
  tabItem: { alignItems: 'center', flex: 1 },
  tabIcon: { color: colors.muted, fontSize: 19 },
  tabLabel: { color: colors.muted, fontSize: 10, marginTop: 3 },
  tabActive: { color: colors.accent, fontWeight: '800' },
});
