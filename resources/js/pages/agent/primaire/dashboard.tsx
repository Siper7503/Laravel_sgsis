import ProfileDashboard, {
    profileDashboardLayout,
} from '@/components/dashboard/profile-dashboard';

export default function PrimaryAgentDashboard() {
    return <ProfileDashboard profile="primaire" />;
}

PrimaryAgentDashboard.layout = profileDashboardLayout;
