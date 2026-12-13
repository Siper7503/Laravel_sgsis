import ProfileDashboard, {
    profileDashboardLayout,
} from '@/components/dashboard/profile-dashboard';

export default function SuperadminDashboard() {
    return <ProfileDashboard profile="superadmin" />;
}

SuperadminDashboard.layout = profileDashboardLayout;
