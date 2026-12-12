"use client";

import * as React from "react";
import {
  ApiError,
  fetchAuthenticatedUser,
  loginRequest,
  logoutRequest,
  registerRequest,
} from "@/lib/api-client";
import type {
  AuthUser,
  LoginPayload,
  RegisterPayload,
} from "@/types/auth";

export type AuthStatus = "loading" | "authenticated" | "unauthenticated";

interface AuthContextValue {
  user: AuthUser | null;
  status: AuthStatus;
  login: (payload: LoginPayload) => Promise<AuthUser>;
  register: (payload: RegisterPayload) => Promise<AuthUser>;
  logout: () => Promise<void>;
  refreshUser: () => Promise<AuthUser | null>;
}

const AuthContext = React.createContext<AuthContextValue | undefined>(
  undefined,
);

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [user, setUser] = React.useState<AuthUser | null>(null);
  const [status, setStatus] = React.useState<AuthStatus>("loading");

  const refreshUser = React.useCallback(async (): Promise<AuthUser | null> => {
    try {
      const currentUser = await fetchAuthenticatedUser();
      setUser(currentUser);
      setStatus("authenticated");
      return currentUser;
    } catch (error) {
      if (error instanceof ApiError && error.status === 401) {
        setUser(null);
        setStatus("unauthenticated");
        return null;
      }
      setUser(null);
      setStatus("unauthenticated");
      return null;
    }
  }, []);

  React.useEffect(() => {
    void refreshUser();
  }, [refreshUser]);

  const login = React.useCallback(
    async (payload: LoginPayload): Promise<AuthUser> => {
      const response = await loginRequest(payload);
      setUser(response.user);
      setStatus("authenticated");
      return response.user;
    },
    [],
  );

  const register = React.useCallback(
    async (payload: RegisterPayload): Promise<AuthUser> => {
      const response = await registerRequest(payload);
      setUser(response.user);
      setStatus("authenticated");
      return response.user;
    },
    [],
  );

  const logout = React.useCallback(async (): Promise<void> => {
    try {
      await logoutRequest();
    } finally {
      setUser(null);
      setStatus("unauthenticated");
    }
  }, []);

  const value = React.useMemo<AuthContextValue>(
    () => ({
      user,
      status,
      login,
      register,
      logout,
      refreshUser,
    }),
    [user, status, login, register, logout, refreshUser],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthContextValue {
  const context = React.useContext(AuthContext);
  if (!context) {
    throw new Error("useAuth harus digunakan di dalam AuthProvider");
  }
  return context;
}
