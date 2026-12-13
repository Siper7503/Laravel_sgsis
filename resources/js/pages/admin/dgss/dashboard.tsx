import ProfileDashboard, {
    profileDashboardLayout,
} from '@/components/dashboard/profile-dashboard';

export default function DgssDashboard() {
    return <ProfileDashboard profile="dgss" />;
}

DgssDashboard.layout = profileDashboardLayout;
