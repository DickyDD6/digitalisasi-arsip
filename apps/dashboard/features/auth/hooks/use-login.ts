"use client";

import { useAuth } from "./use-auth";

export const useLogin = () => {
  const { login, isLoggingIn, loginError } = useAuth();
  return { mutateAsync: login, isPending: isLoggingIn, error: loginError };
};

export const useSsoLogin = () => {
  const { ssoLogin, isSsoLoggingIn, ssoLoginError } = useAuth();
  return {
    mutateAsync: ssoLogin,
    isPending: isSsoLoggingIn,
    error: ssoLoginError,
  };
};
