import { Routes, Route, Navigate } from "react-router-dom";
import { AuthProvider } from "./context/AuthContext";
import ProtectedRoute from "./components/ProtectedRoute";
import Register from "./pages/Register";
import Login from "./pages/Login";
import UserHome from "./pages/UserHome";
import AdminLayout from "./layouts/AdminLayout";
import AdminUsers from "./pages/admin/AdminUsers";
import AdminPermissions from "./pages/admin/AdminPermissions";
import UserLayout from "./layouts/UserLayout";
import Profile from "./pages/Profile";
import AdminProfile from "./pages/admin/AdminProfile";
import AdminGames from "./pages/admin/AdminGames";
import AdminRoles from "./pages/admin/AdminRoles";
import Landing from "./pages/Landing";
import CreateTournament from "./pages/tournament/CreateTournament";
import ManageTournaments from "./pages/tournament/ManageTournaments";
import SubmissionStatus from "./pages/tournament/SubmissionStatus";
import SearchTournaments from "./pages/search/SearchTournaments";
import AdminSubmissions from "./pages/admin/AdminSubmissions";
import AdminSubmissionDetail from "./pages/admin/AdminSubmissionDetail";
import SubmissionDetail from "./pages/tournament/SubmissionDetail";
import TournamentDetail from "./pages/tournament/TournamentDetail";
import ManagedTournamentDetail from "./pages/tournament/ManagedTournamentDetail";
import SearchSquad from "./pages/squad/SearchSquad";
import MySquads from "./pages/squad/MySquads";
import SquadDetail from "./pages/squad/SquadDetail";
import SquadWinRateDetail from "./pages/squad/SquadWinRateDetail";
import SquadAchievementList from "./pages/squad/SquadAchievementList";
import PlayerProfile from "./pages/player/PlayerProfile";
import Obrolan from "./pages/chat/Obrolan";
import Notifications from "./pages/notification/Notifications";
import DaftarTurnamen from "./pages/registration/DaftarTurnamen";
import PendaftaranDetail from "./pages/registration/PendaftaranDetail";
import TurnamenSaya from "./pages/registration/TurnamenSaya";
import KelolaTurnamen from "./pages/kelola/KelolaTurnamen";
import PesertaTurnamen from "./pages/tournament/PesertaTurnamen";
import TournamentCancellation from "./pages/kelola/TournamentCancellation";
import AdminCancellationDetail from "./pages/admin/AdminCancellationDetail";
import MyCommunities from "./pages/komunitas/MyCommunities";
import SearchCommunities from "./pages/komunitas/SearchCommunities";
import CommunityProfile from "./pages/komunitas/CommunityProfile";
import PostDetail from "./pages/komunitas/PostDetail";
import AdminCommunitySubmissions from "./pages/admin/AdminCommunitySubmissions";
import Terms from "./pages/Terms";
import SuspendInfo from "./pages/SuspendInfo";
import AppealForm from "./pages/AppealForm";
import ForgotPassword from "./pages/ForgotPassword";
import AdminAppeals from "./pages/admin/AdminAppeals";
import AdminAppealDetail from "./pages/admin/AdminAppealDetail";
import AdminCommunityAppealDetail from "./pages/admin/AdminCommunityAppealDetail";
import AdminTournamentAppealDetail from "./pages/admin/AdminTournamentAppealDetail";
import CommunityStopped from "./pages/komunitas/CommunityStopped";
import AdminReports from "./pages/admin/AdminReports";
import AdminDashboard from "./pages/admin/AdminDashboard";
import AdminReportDetail from "./pages/admin/AdminReportDetail";
import AdminReportObjectView from "./pages/admin/AdminReportObjectView";

function App() {
  return (
    <AuthProvider>
      <Routes>
        <Route path="/" element={<Landing />} />
        <Route path="/register" element={<Register />} />
        <Route path="/login" element={<Login />} />
        <Route path="/lupa-password" element={<ForgotPassword />} />
        <Route path="/syarat-dan-ketentuan" element={<Terms />} />
        <Route path="/akun-disuspend" element={<SuspendInfo />} />
        <Route path="/akun-disuspend/banding" element={<AppealForm />} />

        {/* Publik: guest boleh melihat daftar turnamen.
            Klik "Lihat Detail" akan diarahkan ke login oleh ProtectedRoute. */}
        <Route element={<UserLayout />}>
          <Route path="/turnamen/cari" element={<SearchTournaments />} />
          <Route path="/komunitas" element={<SearchCommunities />} />
          <Route path="/komunitas/:id" element={<CommunityProfile />} />
        </Route>

        {/* Khusus user biasa: admin diarahkan ke /admin */}
        <Route element={<ProtectedRoute userOnly />}>
          <Route element={<UserLayout />}>
            <Route path="/home" element={<UserHome />} />
            <Route
              path="/turnamen/pengajuan/:id"
              element={<SubmissionDetail />}
            />

            <Route
              path="/turnamen/detail/:id"
              element={<ManagedTournamentDetail />}
            />
            <Route path="/turnamen/cari/:id" element={<TournamentDetail />} />
            <Route path="/turnamen/buat" element={<CreateTournament />} />
            <Route path="/turnamen/kelola" element={<ManageTournaments />} />
            <Route path="/turnamen/:id/kelola" element={<KelolaTurnamen />} />
            <Route path="/turnamen/ikut/:id" element={<PesertaTurnamen />} />
            <Route
              path="/turnamen/status-pengajuan"
              element={<SubmissionStatus />}
            />
            <Route path="/turnamen/saya" element={<TurnamenSaya />} />
            <Route path="/turnamen/:id/daftar" element={<DaftarTurnamen />} />
            <Route
              path="/turnamen/:id/pembatalan"
              element={<TournamentCancellation />}
            />
            <Route path="/pendaftaran/:id" element={<PendaftaranDetail />} />
            <Route path="/squad/cari" element={<SearchSquad />} />
            <Route path="/squad/saya" element={<MySquads />} />
            <Route path="/squad/:id" element={<SquadDetail />} />
            <Route path="/squad/:id/winrate" element={<SquadWinRateDetail />} />
            <Route
              path="/squad/:id/lencana"
              element={<SquadAchievementList />}
            />
            <Route path="/player/:id" element={<PlayerProfile />} />
            <Route path="/obrolan" element={<Obrolan />} />
            <Route path="/obrolan/:id" element={<Obrolan />} />
            <Route path="/notifikasi" element={<Notifications />} />
            <Route path="/komunitas-saya" element={<MyCommunities />} />
            <Route
              path="/komunitas/:id/posting/:postId"
              element={<PostDetail />}
            />
            <Route
              path="/komunitas/:id/penghentian"
              element={<CommunityStopped />}
            />
          </Route>
        </Route>

        {/* Semua yang sudah login */}
        <Route element={<ProtectedRoute />}>
          <Route element={<UserLayout />}>
            <Route path="/profile" element={<Profile />} />
          </Route>
        </Route>

        {/* Khusus admin. Backend tetap menolak dengan 403 kalau bukan admin. */}
        <Route element={<ProtectedRoute adminOnly />}>
          <Route path="/admin" element={<AdminLayout />}>
            <Route index element={<Navigate to="/admin/dashboard" replace />} />
            <Route path="dashboard" element={<AdminDashboard />} />
            <Route path="users" element={<AdminUsers />} />
            <Route path="roles" element={<AdminRoles />} />
            <Route path="permissions" element={<AdminPermissions />} />
            <Route path="profile" element={<AdminProfile />} />
            <Route path="games" element={<AdminGames />} />
            <Route path="pengajuan" element={<AdminSubmissions />} />
            <Route
              path="pengajuan/pembatalan/:id"
              element={<AdminCancellationDetail />}
            />
            <Route path="pengajuan/:id" element={<AdminSubmissionDetail />} />
            <Route
              path="komunitas/pengajuan"
              element={<AdminCommunitySubmissions />}
            />
            <Route path="laporan" element={<AdminReports />} />
            <Route path="laporan/banding" element={<AdminAppeals />} />
            <Route path="laporan/banding/:id" element={<AdminAppealDetail />} />
            <Route
              path="laporan/banding/komunitas/:id"
              element={<AdminCommunityAppealDetail />}
            />
            <Route
              path="laporan/banding/turnamen/:id"
              element={<AdminTournamentAppealDetail />}
            />
            <Route path="laporan/:jenis/:id" element={<AdminReportDetail />} />
            <Route
              path="laporan/:jenis/:id/objek"
              element={<AdminReportObjectView />}
            />
          </Route>
        </Route>
      </Routes>
    </AuthProvider>
  );
}

export default App;
