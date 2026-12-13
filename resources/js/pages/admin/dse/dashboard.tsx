import ProfileDashboard, {
    profileDashboardLayout,
} from '@/components/dashboard/profile-dashboard';

export default function DseDashboard() {
    return <ProfileDashboard profile="dse" />;
}

DseDashboard.layout = profileDashboardLayout;
