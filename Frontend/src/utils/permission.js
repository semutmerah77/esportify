export const formatPermission = (name) => {
  const text = name.replace(/_/g, " ");
  return text.charAt(0).toUpperCase() + text.slice(1);
};

export const RESTRICTED_PERMISSIONS = [
  "kelola_permission",
  "atur_permission_user",
];

export const PERMISSION_DENIED_EVENT = "esportify:permission-denied";

export const can = (user, name) => {
  const list = user?.permissions;
  if (!Array.isArray(list)) return true;
  return list.includes(name);
};

export const isPermissionDenied = (err) =>
  err?.status === 403 && err?.code === "tidak_punya_permission";
