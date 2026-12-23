import { Navigate, useLocation, useParams } from "react-router-dom";

function TournamentRedirect() {
  const { id } = useParams();
  const { search } = useLocation();
  return <Navigate to={`/turnamen/cari/${id}${search}`} replace />;
}

export default TournamentRedirect;
