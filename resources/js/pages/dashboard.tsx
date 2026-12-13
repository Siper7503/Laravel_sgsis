import ProfileDashboard, {
    profileDashboardLayout,
} from '@/components/dashboard/profile-dashboard';

export default function Dashboard() {
    return <ProfileDashboard profile="usager" />;
}

Dashboard.layout = profileDashboardLayout;
