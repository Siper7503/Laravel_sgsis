import ProfileDashboard, {
    profileDashboardLayout,
} from '@/components/dashboard/profile-dashboard';

export default function SecondaryAgentDashboard() {
    return <ProfileDashboard profile="secondaire" />;
}

SecondaryAgentDashboard.layout = profileDashboardLayout;
