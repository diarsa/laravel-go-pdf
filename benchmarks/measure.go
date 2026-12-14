//go:build darwin || linux

// Development-only process measurement. Uses wait4 rusage, without sampling ps.
package main

import (
	"context"
	"encoding/json"
	"os"
	"os/exec"
	"runtime"
	"syscall"
	"time"
)

func main() {
	if len(os.Args) < 3 {
		os.Exit(2)
	}
	ctx, cancel := context.WithTimeout(context.Background(), 120*time.Second)
	defer cancel()
	cmd := exec.CommandContext(ctx, os.Args[2], os.Args[3:]...)
	cmd.Stdout = os.Stdout
	cmd.Stderr = os.Stderr
	start := time.Now()
	e := cmd.Run()
	result := map[string]any{"seconds": time.Since(start).Seconds(), "rss_bytes": nil, "cpu_user_s": nil, "cpu_sys_s": nil, "status": "failed", "exit_code": -1}
	if cmd.ProcessState != nil {
		code := cmd.ProcessState.ExitCode()
		result["exit_code"] = code
		result["cpu_user_s"] = cmd.ProcessState.UserTime().Seconds()
		result["cpu_sys_s"] = cmd.ProcessState.SystemTime().Seconds()
		if usage, ok := cmd.ProcessState.SysUsage().(*syscall.Rusage); ok {
			rss := usage.Maxrss
			if runtime.GOOS == "linux" {
				rss *= 1024
			}
			result["rss_bytes"] = rss
		}
		if e == nil {
			result["status"] = "ok"
		}
	}
	if ctx.Err() != nil {
		result["status"] = "timeout"
	}
	b, _ := json.Marshal(result)
	_ = os.WriteFile(os.Args[1], b, 0600)
	if e != nil {
		os.Exit(1)
	}
}
